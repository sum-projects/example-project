# API

## Conventions

The API is the `Api` channel of the delivery layer (`src/Delivery/Api`, see the [architecture document](03-architecture.md#entry-points)). Its controllers dispatch the commands and queries that the modules expose in `Contracts`, and the channel owns the conventions below.

- Base path `/api/v1`. JSON only (`application/json`); errors use `application/problem+json`.
- Property names are `camelCase`. Timestamps are ISO 8601 in UTC. Identifiers are UUID v7 strings.
- Money is an object: `{"amount": 150000, "currency": "EUR"}` with the amount in minor units.
- Resources are created with `POST` on the collection and answer `201 Created` with a `Location` header and `{"id": "..."}`.
- State changes are modelled as actions: `POST /resource/{id}/action`. They answer `204 No Content`. Actions express business intent and map one-to-one to commands; there is no generic `PATCH`.
- Operations completed asynchronously answer `202 Accepted`.
- Lists accept `page` (default 1) and `perPage` (default 20, maximum 100) and answer:

```json
{
  "items": [],
  "page": 1,
  "perPage": 20,
  "total": 0
}
```

- An OpenAPI description is generated from the code and served at `/api/doc.json`, with a browsable UI at `/api/doc` in the development environment.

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

The linked resources may answer `404` for a short moment until the event is processed.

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

Customers are created only by converting a lead.

### Deals

| Method | Path | Body | Success | Command or query |
| --- | --- | --- | --- | --- |
| GET | `/deals` | filters: `stage`, `customerId`, `ownerId` | 200 | `ListDeals` |
| GET | `/deals/{id}` | | 200 | `GetDeal` |
| POST | `/deals/{id}/advance` | | 204 | `AdvanceDeal` |
| POST | `/deals/{id}/change-value` | `value` | 204 | `ChangeDealValue` |
| POST | `/deals/{id}/win` | | 204 | `WinDeal` |
| POST | `/deals/{id}/lose` | `reason` | 204 | `LoseDeal` |

Deals are created only by converting a lead.

### Operations

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/health` | Liveness and the state of the backing services; outside the versioned base path |

`/health` is not part of the `Api` channel. It belongs to no module and is served from `Shared/UserInterface`.

`/health` runs one check per backing service and reports them in a fixed order. Every answer is `application/json`, has the same shape and carries a `Cache-Control` header with the `no-store` directive:

```json
{
  "status": "ok",
  "checks": {
    "database": "ok",
    "redis": "ok",
    "elasticsearch": "ok",
    "rabbitmq": "ok"
  }
}
```

| Check | Passes when | Kind | Gives up after |
| --- | --- | --- | --- |
| `database` | PostgreSQL answers a query | Required | 3 seconds |
| `redis` | Redis answers a ping | Optional | 1 second |
| `elasticsearch` | The cluster reports its health and it is not red | Optional | 1 second |
| `rabbitmq` | The broker answers the AMQP greeting and accepts a connection with the application's credentials | Optional | 1 second per step |

Every check is `ok` or `fail`. A check fails whether the service is unreachable, refuses the credentials or does not exist. The overall `status` follows from the kind of the checks that failed ([ADR 0015](adr/0015-health-reports-every-backing-service.md)):

| `status` | When | HTTP status |
| --- | --- | --- |
| `ok` | Every check passed | 200 |
| `degraded` | The required check passed and at least one optional check failed | 200 |
| `fail` | The required check failed | 503 |

The database is required because every use case needs it. The other three are optional because the API serves requests without them: a cache that cannot be reached degrades to misses, nothing reads Elasticsearch yet, and the outbox holds integration events while the broker is away.

A service that refuses the connection fails its check at once. One that does not respond at all is given up on after the time in the table, so the answer arrives within about six seconds even when no service responds. The RabbitMQ check awaits the broker's first answer on a plain socket before it opens the connection, because the extension's own handshake timeout is fixed at 12 seconds. A broker that answers the greeting and then hangs is not covered by the one-second bound. Each probe leaves a "client unexpectedly closed TCP connection" warning in the broker's log.

The `503` reports a state rather than a failed request, so it is not a problem details document, and no answer exposes internal details such as exception messages. The cause of a failed check is written to the log instead.

## Errors

Every error is an RFC 9457 problem details document:

```json
{
  "type": "https://crm.example/problems/lead-not-qualified",
  "title": "Lead is not qualified",
  "status": 409,
  "detail": "Only a qualified lead can be converted; the lead is in status \"contacted\".",
  "instance": "/api/v1/leads/0193a1b2-.../convert"
}
```

Validation errors add a `violations` array:

```json
{
  "type": "https://crm.example/problems/validation-failed",
  "title": "Validation failed",
  "status": 422,
  "violations": [
    {"property": "email", "message": "This value is not a valid email address."}
  ]
}
```

| Status | When | Failure type |
| --- | --- | --- |
| 400 | Malformed JSON or an invalid identifier format | None: the channel rejects the request before a command or query exists |
| 404 | The resource does not exist | `NotFound` |
| 409 | The operation is not allowed in the resource's current state, a uniqueness conflict, or an optimistic-lock conflict | `Conflict` |
| 422 | The request is well formed but a value is invalid | `InvalidValue` |
| 500 | Unexpected error; no internal details are exposed | Any exception that is not a `Failure` |

Each domain exception carries one stable code, which is the last segment of the problem `type` (`lead-not-qualified`). The channel takes the status from the shared failure type the exception extends and never names a module's exception class. The codes are listed in the OpenAPI description.

Two codes come from the buses and not from a module. `validation-failed` is the `ValidationFailed` failure: its violations become the `violations` array, and `property` is the path of the invalid property on the command or query. `concurrent-modification` is the optimistic-lock conflict: another request changed the same resource first, and the client may read it again and retry.
