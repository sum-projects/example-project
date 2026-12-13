# API

## Conventions

The API is the `Api` channel of the delivery layer (`src/Delivery/Api`, see the [architecture document](03-architecture.md#entry-points)). Its controllers dispatch the commands and queries that the modules expose in `Contracts`, and the channel owns the conventions below.

- Base path `/api/v1`. JSON only (`application/json`); errors use `application/problem+json`.
- Every request under `/api/v1/` carries an access token: `Authorization: Bearer <token>` (see [Authentication](#authentication)).
- Property names are `camelCase`. Timestamps are ISO 8601 in UTC, to the second, with the suffix `Z`. Identifiers are UUID v7 strings, except a representative's (`ownerId`), which is the identity provider's and may be a UUID of any version.
- A request body needs the header `Content-Type: application/json`. Properties the API does not know are ignored.
- Money is an object: `{"amount": 150000, "currency": "EUR"}` with the amount in minor units.
- Resources are created with `POST` on the collection and answer `201 Created` with a `Location` header and `{"id": "..."}`.
- State changes are modelled as actions: `POST /resource/{id}/action`. They answer `204 No Content`. Actions express business intent and map one-to-one to commands; there is no generic `PATCH`.
- Operations completed asynchronously answer `202 Accepted`.
- Lists accept `page` (default 1, maximum 1,000,000) and `perPage` (default 20, maximum 100). They are sorted from the newest to the oldest. A page past the last one is empty and still carries the `total`:

```json
{
  "items": [],
  "page": 1,
  "perPage": 20,
  "total": 0
}
```

- An OpenAPI 3.0.3 description of the routes under `/api/v1/` is generated from attributes on the controllers and DTOs and served at `/api/doc.json` in every environment, with Swagger UI at `/api/doc` in the development environment only ([ADR 0025](adr/0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md)). It is the contract the channel's tests validate every exchange against, and `make api-fuzz` fuzzes the running API from it.

## Authentication

The API is an OAuth 2.0 resource server of an OpenID Connect provider ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). It never issues tokens and keeps no session: every request under `/api/v1/` brings an access token in the header `Authorization: Bearer`, and the API verifies it on its own, against the keys the provider publishes. A token in the query string or in the body is not read.

A token is accepted when all of these hold:

| Claim or part | Rule |
| --- | --- |
| Signature | ES256, by a key in the provider's published key set |
| `iss` | Exactly the configured issuer (`OIDC_ISSUER`); in development `https://localhost:8443/realms/crm` |
| `aud` | Contains `crm-api` (`OIDC_AUDIENCE`). The provider adds it when the client asks for the scope `crm-api` |
| `exp`, `iat`, `nbf` | The token has not expired and is already valid. Tokens live five minutes |
| `sub` | A UUID of any version, in canonical form: it becomes the `SalesRepId` of the caller |

Every authenticated caller may do everything; there are no roles, so the API never answers 403. The caller is not taken as an input of any endpoint: a representative a use case needs, such as the owner in `POST /leads/{id}/assign`, is named in the request.

Without a valid token a route under `/api/v1/` answers `401` with a problem details document (`type` `about:blank`, `title` `Unauthorized`) and the header `WWW-Authenticate`:

| Request | `WWW-Authenticate` | `detail` |
| --- | --- | --- |
| No bearer token: no `Authorization` header, or another scheme; Symfony matches the scheme `Bearer` with this exact case, so `bearer` counts as another scheme | `Bearer realm="crm-api"` | `The request carries no access token.` |
| A token that fails any rule above | `Bearer realm="crm-api", error="invalid_token"` | `The access token is invalid or has expired.` |

The answer never says which rule failed; the reason is in the log. While the identity provider is unreachable and the cached keys have expired, a valid token is answered the same way, `401` with `error="invalid_token"`, and `/health` reports `identity_provider` as `fail`. Routing comes first, so a path that matches no route answers `404` and a wrong method `405` without a token. Everything else comes after the token: a request without one gets `401` even when its body or its path identifier is malformed.

These need no token: `/health`, `/api/doc.json` and, in development, the Swagger UI at `/api/doc`. The OpenAPI description declares the scheme `bearerAuth` (HTTP bearer, JWT) for every operation and a `401` answer, with its `WWW-Authenticate` header, on each. In the Swagger UI, "Authorize" takes a token.

In the development stack the provider is Keycloak, and `make token` prints a token for manual calls:

```
curl -H "Authorization: Bearer $(make -s token)" https://localhost/api/v1/leads
```

The token belongs to the client `crm-tools` of the realm `crm`, through its service account, and expires after five minutes ([infrastructure document](05-infrastructure.md#keycloak)).

## Endpoints

### Leads

| Method | Path | Body | Success | Command or query |
| --- | --- | --- | --- | --- |
| POST | `/leads` | `firstName`, `lastName`, `email`, `companyName?`, `source` | 201 | `CaptureLead` |
| GET | `/leads` | filters: `status`, `ownerId`, `source` | 200 | `ListLeads` |
| GET | `/leads/{id}` | | 200 | `GetLead` |
| POST | `/leads/{id}/assign` | `ownerId` | 204 | `AssignLeadOwner` |
| POST | `/leads/{id}/contact` | | 204 | `MarkLeadContacted` |
| POST | `/leads/{id}/qualify` | `estimatedValue` | 204 | `QualifyLead` |
| POST | `/leads/{id}/disqualify` | `reason` | 204 | `DisqualifyLead` |
| POST | `/leads/{id}/convert` | | 202 | `ConvertLead` |

Converting answers `202` because the customer and the deal are created asynchronously:

```json
{
  "customerId": "0193a1b2-...",
  "dealId": "0193a1b2-...",
  "links": {
    "customer": "/api/v1/customers/0193a1b2-...",
    "deal": "/api/v1/deals/0193a1b2-..."
  }
}
```

Each link answers `404` for a short moment, until its module has handled the conversion: the customer link until `Customers` has registered the customer, the deal link until `Sales` has opened the deal. The two happen independently, in either order. A lead converted before `Sales` existed (milestone M5) has a customer and no deal, and never gets one: no queue of `Sales` was bound to the conversion then, so the broker dropped the deal's copy. A lead converted before `Customers` existed (milestone M4) got neither, because nothing published the conversion then.

What a request accepts:

| Property | Rule |
| --- | --- |
| `firstName`, `lastName` | Required, 1 to 100 characters |
| `email` | Required, an email address of at most 254 characters |
| `companyName` | Optional, 1 to 200 characters; leave it out or send `null` for none |
| `source` | Required: `website`, `referral`, `event`, `cold_call` or `other` |
| `ownerId` | Required, a UUID of any version (RFC 9562, canonical form): the representative's identifier at the identity provider |
| `estimatedValue` | Required: `amount` is an integer greater than zero, `currency` an active ISO 4217 code |
| `reason` | Required, 1 to 500 characters |

The filters of the list are combined with "and". A filter that is given empty (`?status=`) is invalid and answered with `validation-failed`; leave the filter out instead. `status` is one of `new`, `contacted`, `qualified`, `converted` and `disqualified`; `ownerId` is a UUID of any version, and any other value is answered with `validation-failed`.

Lead representation:

```json
{
  "id": "0193a1b2-...",
  "firstName": "Ada",
  "lastName": "Nowak",
  "email": "ada@example.com",
  "companyName": "Example Ltd",
  "source": "website",
  "status": "qualified",
  "ownerId": "0193a1b2-...",
  "estimatedValue": {"amount": 150000, "currency": "EUR"},
  "disqualificationReason": null,
  "createdAt": "2026-11-14T10:00:00Z",
  "updatedAt": "2026-11-14T12:30:00Z"
}
```

### Customers

| Method | Path | Body | Success | Command or query |
| --- | --- | --- | --- | --- |
| GET | `/customers` | filters: `status` | 200 | `ListCustomers` |
| GET | `/customers/{id}` | | 200 | `GetCustomer` |
| POST | `/customers/{id}/archive` | | 204 | `ArchiveCustomer` |

Customers are created only by converting a lead, and appear once the module `Customers` has handled the conversion.

The list takes one filter. `status` is `active` or `archived`; a filter that is given empty (`?status=`) is invalid and answered with `validation-failed`, so leave it out instead. The list is paginated and sorted like every other.

Customer representation. `companyName` is `null` for a customer without a company, and `leadId` is the lead the customer was converted from:

```json
{
  "id": "0193a1b2-...",
  "firstName": "Ada",
  "lastName": "Nowak",
  "email": "ada@example.com",
  "companyName": "Example Ltd",
  "status": "active",
  "leadId": "0193a1b2-...",
  "createdAt": "2026-11-14T12:30:01Z",
  "updatedAt": "2026-11-14T12:30:01Z"
}
```

### Deals

| Method | Path | Body | Success | Command or query |
| --- | --- | --- | --- | --- |
| GET | `/deals` | filters: `stage`, `customerId`, `ownerId` | 200 | `ListDeals` |
| GET | `/deals/{id}` | | 200 | `GetDeal` |
| POST | `/deals/{id}/advance` | | 204 | `AdvanceDeal` |
| POST | `/deals/{id}/change-value` | `value` | 204 | `ChangeDealValue` |
| POST | `/deals/{id}/win` | | 204 | `WinDeal` |
| POST | `/deals/{id}/lose` | `reason` | 204 | `LoseDeal` |

Deals are created only by converting a lead, and appear once the module `Sales` has handled the conversion. A deal opens in the stage `discovery`, with the lead's estimated value, the lead's owner and the title `<company or first and last name> - initial deal`.

What a request accepts:

| Property | Rule |
| --- | --- |
| `value` | Required: `amount` is an integer greater than zero, `currency` an active ISO 4217 code, as `estimatedValue` of a lead |
| `reason` | Required, 1 to 500 characters |

The filters of the list are combined with "and". A filter that is given empty (`?stage=`) is invalid and answered with `validation-failed`; leave the filter out instead. `stage` is one of `discovery`, `proposal`, `negotiation`, `won` and `lost`; `customerId` is a UUID v7 and `ownerId` a UUID of any version, and any other value is answered with `validation-failed`. The list is paginated and sorted like every other.

The list is served from a search index that follows the deals asynchronously ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md)). A deal that was just opened, advanced, revalued, won or lost appears in the list, or shows its new state there, a moment after `/deals/{id}` does, normally within about a second and later while the platform is catching up. `/deals/{id}` always answers the current state; a client that has just acted on a deal reads it there. Items and `total` of one answer always agree with each other. What the client sees does not depend on where an answer came from: when the index cannot answer, and for a page that reaches past the first 10,000 matching deals (`(page - 1) * perPage + perPage` above 10,000) and lies inside the data, the list is read from the database instead, with the same shape, filters, order and `total`, and without the lag. A page that starts past the last matching deal is empty, and its `total` comes from the index, so it can lag like the rest of the list.

The actions follow the pipeline. `advance` moves a deal from `discovery` to `proposal` and from `proposal` to `negotiation`; a deal in `negotiation` is won or lost instead. `win` needs a deal in `negotiation`, and `lose` any open stage. `change-value` replaces the value of an open deal with a value in the same currency; sending the value the deal already has changes nothing and still answers `204`. A won or lost deal accepts no action.

| Action | Codes it can answer besides success, `deal-not-found` (404) and `concurrent-modification` (409) |
| --- | --- |
| `advance` | `deal-already-closed`, `deal-already-in-negotiation` (409) |
| `change-value` | `deal-already-closed` (409); `validation-failed`, `unknown-currency`, `deal-currency-mismatch` (422) |
| `win` | `deal-already-closed`, `deal-not-in-negotiation` (409) |
| `lose` | `deal-already-closed` (409); `validation-failed` (422) |

The rules of the request are checked before the deal is loaded, so a malformed body is answered with `validation-failed` even for a deal that does not exist or is closed. `deal-value-not-positive` and `invalid-loss-reason` exist in the domain, but the request rules refuse such values first.

Deal representation. `leadId` is the lead the deal was converted from, `lossReason` is `null` unless the deal was lost, and `closedAt` is `null` while the deal is open:

```json
{
  "id": "0193a1b2-...",
  "customerId": "0193a1b2-...",
  "leadId": "0193a1b2-...",
  "title": "Example Ltd - initial deal",
  "value": {"amount": 150000, "currency": "EUR"},
  "stage": "lost",
  "ownerId": "0193a1b2-...",
  "lossReason": "The customer chose another supplier.",
  "createdAt": "2026-11-14T12:30:01Z",
  "updatedAt": "2026-11-20T09:15:00Z",
  "closedAt": "2026-11-20T09:15:00Z"
}
```

### Operations

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/health` | Liveness and the state of the backing services; outside the versioned base path |

`/health` is not part of the `Api` channel and needs no token. It belongs to no module and is served from `Shared/UserInterface`.

`/health` runs one check per backing service and reports them in a fixed order. Every answer is `application/json`, has the same shape and carries a `Cache-Control` header with the `no-store` directive:

```json
{
  "status": "ok",
  "checks": {
    "database": "ok",
    "redis": "ok",
    "elasticsearch": "ok",
    "rabbitmq": "ok",
    "identity_provider": "ok"
  }
}
```

| Check | Passes when | Kind | Gives up after |
| --- | --- | --- | --- |
| `database` | PostgreSQL answers a query | Required | 3 seconds |
| `redis` | Redis answers a ping | Optional | 1 second |
| `elasticsearch` | The cluster reports its health and it is not red | Optional | 1 second |
| `rabbitmq` | The broker completes the TLS handshake, answers the AMQP greeting and accepts a connection with the application's credentials | Optional | 1 second per step |
| `identity_provider` | The provider's discovery document answers 200 and names the configured issuer (`OIDC_ISSUER`) as its `issuer` | Optional | 1 second |

Every check is `ok` or `fail`. A check fails whether the service is unreachable, refuses the credentials, presents a certificate that cannot be verified or that does not name its host, or does not exist. The overall `status` follows from the kind of the checks that failed ([ADR 0015](adr/0015-health-reports-every-backing-service.md)):

| `status` | When | HTTP status |
| --- | --- | --- |
| `ok` | Every check passed | 200 |
| `degraded` | The required check passed and at least one optional check failed | 200 |
| `fail` | The required check failed | 503 |

The database is required because every use case needs it. The other four are optional because the API serves requests without them: a cache that cannot be reached degrades to misses, the list of deals is read from the database while Elasticsearch is away, the outbox holds integration events while the broker is away, and the provider's keys stay cached for ten minutes, so tokens are still verified while the provider is away for a short time ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)).

A service that refuses the connection fails its check at once. One that does not respond at all is given up on after the time in the table, so the answer arrives within about seven seconds even when no service responds. The RabbitMQ check awaits the broker's first answer on a plain socket before it opens the connection, because the extension's own handshake timeout is fixed at 12 seconds. A broker that answers the greeting and then hangs is not covered by the one-second bound. Each probe leaves a "client unexpectedly closed TCP connection" warning in the broker's log.

The `503` reports a state rather than a failed request, so it is not a problem details document, and no answer exposes internal details such as exception messages. The cause of a failed check is written to the log instead.

## Errors

Every error is an RFC 9457 problem details document:

```json
{
  "type": "https://crm.example/problems/lead-not-qualified",
  "title": "Lead not qualified",
  "status": 409,
  "detail": "Only a qualified lead can be converted; the lead is in status \"contacted\".",
  "instance": "/api/v1/leads/0193a1b2-.../convert"
}
```

Validation errors add a `violations` array. `property` is the path of the value in the request, as the client sent it (`email`, `estimatedValue.amount`):

```json
{
  "type": "https://crm.example/problems/validation-failed",
  "title": "Validation failed",
  "status": 422,
  "detail": "The request contains invalid values.",
  "instance": "/api/v1/leads",
  "violations": [
    {"property": "email", "message": "This value is not a valid email address."}
  ]
}
```

| Status | When | Failure type |
| --- | --- | --- |
| 400 | The body is not JSON, or the identifier in the path is not a UUID v7 | None: the channel rejects the request before a command or query exists |
| 401 | The request carries no access token, or one that is invalid or has expired; with `WWW-Authenticate` (see [Authentication](#authentication)) | None: the channel's firewall rejects the request before anything else but routing |
| 404 | The resource does not exist | `NotFound` |
| 404, 405 | No route has the path, or the route does not accept the method | None: routing |
| 409 | The operation is not allowed in the resource's current state, a uniqueness conflict, or an optimistic-lock conflict | `Conflict` |
| 415 | The body is not declared as JSON | None: the channel rejects the request |
| 422 | The request is well formed but a value is missing, has the wrong type or is invalid. This includes an identifier in the body or in a filter | `InvalidValue` |
| 500 | Unexpected error; no internal details are exposed | Any exception that is not a `Failure` |

Each domain exception carries one stable code, which is the last segment of the problem `type` (`lead-not-qualified`). The channel takes the status from the shared failure type the exception extends and never names a module's exception class. `title` is the code in words, and `detail` is the message of the exception. The codes of a module are listed in the [domain model](02-domain-model.md).

An error without a code has the `type` `about:blank` and the phrase of the HTTP status as its `title`, as RFC 9457 provides: an unknown route, a method that is not allowed, a body that is not JSON. The two errors of routing have no `detail`. An unexpected error is the same without a `detail`, in every environment; its cause is in the log.

The rules apply to every path under `/api/`, including one that matches no route. Other paths, such as `/health`, are not touched.

Two codes come from the buses and not from a module. `validation-failed` is the `ValidationFailed` failure: its violations become the `violations` array. A value of the wrong type, found while the request is read, is reported in the same form, before and apart from the rules on values. `concurrent-modification` is the optimistic-lock conflict: another request changed the same resource first, and the client may read it again and retry.
