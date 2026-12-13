# 0025. OpenAPI from attributes, enforced by the channel's tests and by fuzzing

Status: Accepted (2026-12-11). Schemathesis verifies Caddy's certificate against Caddy's local root instead of running with TLS verification off, by [0033](0033-credentials-and-tls-for-the-backing-services.md). The description declares a bearer security scheme and a 401 on every operation, and Schemathesis authenticates with real tokens, by [0034](0034-stateless-authentication-with-an-oidc-resource-server.md).

## Context

The `Api` channel had endpoints and no machine-readable description; the roadmap placed the OpenAPI description in milestone M6. A client of the channel had the [API document](../04-api.md) and nothing it could generate code from or test against. The user asked for the description now.

A description written next to the code says what the code does only as long as someone keeps the two in step. The channel already repeats one thing by design: a request DTO carries no constraints, the command or query declares them ([ADR 0022](0022-request-mapping-and-problem-details-in-the-api-channel.md)), and a description that tells the client the rules has to restate them.

## Decision

**Generation.** nelmio/api-doc-bundle 5.14, with zircote/swagger-php 7, generates an OpenAPI 3.0.3 description of the routes under `/api/v1/` (`src/Delivery/config/packages/nelmio_api_doc.yaml`). It is served at `/api/doc.json` in every environment. A Swagger UI is served at `/api/doc` in development only (`when@dev` in `src/Delivery/config/routes.yaml`); it needs symfony/twig-bundle and symfony/asset. The bundle is registered in `config/bundles.php` by hand: its Flex recipe is a contrib recipe, and the project does not apply contrib recipes.

**Description by attributes.** Each controller's `__invoke` carries `OA\Get` or `OA\Post` with a summary and a tag, and an `OA\Response` for each answer. The request and response DTOs carry `OA\Property`. Nelmio describes `#[MapRequestPayload]` bodies and `#[MapQueryString]` parameters itself. The channel's own attributes live in `src/Delivery/Api/OpenApi/`:

- `ProblemResponse(status, description)`: an `application/problem+json` answer with the schema of `Problem`.
- `ResourceIdInPath(resource)`: the `{id}` path parameter, a UUID v7.
- `UuidV7`: the pattern and the example of a UUID v7, for properties that hold one.

**Restated rules, checked twice.** A request DTO still carries no validation constraints; ADR 0022 stands. Its `OA\Property` attributes restate for the client the rules the command or query declares: lengths, enumerations, the UUID v7 pattern, the bound of a 64-bit integer. The repetition is guarded twice:

- Every functional test of the channel validates the exchange against the served description. `tests/Support/ApiTestCase` validates every response of a route under `/api/v1/`, and every request that succeeded, with osteel/openapi-httpfoundation-testing on league/openapi-psr7-validator. That validator supports OpenAPI 3.0, hence 3.0.3. A test fails when a route under `/api/v1/` is not described.
- `make api-fuzz` runs Schemathesis 4.35.3 (the Docker image `schemathesis/schemathesis:4.35.3`) against the running stack. It generates requests from the description and runs every check of Schemathesis on the answers: no server errors, documented status codes, content types and headers, conforming response schemas, invalid data refused, and the checks of its stateful phase. The check `positive_data_acceptance` is excluded. A schema cannot state every rule on values (an active ISO 4217 currency, no control characters, a name that is blank after trimming, the HTML5 rule for an address), and the API answers a request that breaks one with a documented 422.

Schemathesis shares the network of the `php` container and calls `https://localhost` with TLS verification off, because Caddy serves `localhost` with a certificate of its own authority. It writes to the development database. CI migrates that database and runs `make api-fuzz` after the quality gate; it is not part of `make qa`.

## Consequences

- The description is generated from the code that answers, and the tests fail when the two disagree. A client can rely on it.
- A rule on a value is written twice: as a constraint on the command and as a property of the request DTO. A description stricter than the command is caught: the tests send requests the command accepts, and the validation of a successful request fails. A description looser than the command is not caught by the fuzzing, because `positive_data_acceptance` is off and the 422 is documented; that direction is left to review.
- The functional tests of the channel need the description, so a broken attribute fails every one of them, not one test.
- Fuzzing leaves data in the development database.
- The OpenAPI description leaves milestone M6.
- Twig is installed for the Swagger UI only, and its bundle is loaded in development only.
- The attributes of swagger-php 7 that the description is written with (`OA\Response`, `OA\PathParameter`, Nelmio's `Model`) are deprecated there and removed in swagger-php 8. NelmioApiDocBundle 5.14 requires swagger-php 7, so they stay until the bundle supports 8; moving then rewrites `ProblemResponse`, `ResourceIdInPath` and the attributes of every endpoint.

## Alternatives considered

- **A hand-written description, spec first, validated against the code.** Rejected: the same validation, and a second document to keep in step by hand.
- **API Platform.** Rejected: it would own the resources and the request cycle, against the command and query buses and against the delivery layer.
- **The description without validation against the exchanges.** Rejected by the user.
- **No fuzzing.** Rejected by the user.
