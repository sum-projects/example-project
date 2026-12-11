# 0022. Request mapping and problem details in the Api channel

Status: Accepted (2026-12-10)

## Context

The `Api` channel is the first code that reads a request body and answers with an error document. The [API document](../04-api.md) fixed the format of both and left open how a request becomes an object, who reports which error, and what a problem looks like that has no failure code. Symfony's `#[MapRequestPayload]` needs the Serializer component, which was not installed.

## Decision

**Request mapping** uses `#[MapRequestPayload]` and `#[MapQueryString]` on request DTOs of the channel, with `symfony/serializer`, `symfony/property-access` and `symfony/property-info` as new dependencies. A request DTO describes the shape and the types of the input and carries no constraints; the rules on values are declared on the command or query ([ADR 0009](0009-vendor-free-application-and-contracts.md)).

**Names in violations** are the names the client sent. A violation found by the bus names a property of the command or query. Where that differs from the request, as `estimatedValueAmount` differs from `estimatedValue.amount`, the route of the endpoint declares the translation.

**Identifiers in the path** are checked by the channel, and a malformed one is a 400: the request addresses nothing. An identifier in the body or in a filter is a value like any other, checked by a constraint, and a malformed one is a 422 with a violation.

**Problem details** are built by one exception listener for every path under `/api/`:

| Thrown | `type` | `title` | `detail` |
| --- | --- | --- | --- |
| A `Failure` | The base URI and the failure code | The code in words | The message of the failure |
| A request that cannot be mapped to the types of its DTO | As for `validation-failed` | As for `validation-failed` | As for `validation-failed`, with the violations |
| Any other HTTP exception of the framework | `about:blank` | The phrase of the status | The message of the exception; none from 500 up, and none for an unknown route or method |
| Anything else | `about:blank` | Internal Server Error | None |

A request that the channel or the domain refuses is logged at the level `info`: a `Failure`, and the 400, 415 and 422 of the request mapping. Everything else keeps the level the framework gives it.

## Consequences

- A client learns everything that is wrong with the types at once, and then everything that is wrong with the values. The two are separate rounds.
- A message of a `Failure` reaches the client, so it must be fit to be read there and free of personal data.
- The base URI `https://crm.example/problems/` identifies a problem and does not resolve.
- In development an unexpected error shows no stack trace in the answer either; it is in the log.

## Alternatives considered

- **A value resolver written for the channel.** Rejected by the user: no new package, but types, nested objects and error reporting would be ours to maintain.
- **Mapping the request straight onto the command.** Rejected: the identifier comes from the path or from the channel, the nested money object is not the command's shape, and the module's contract would be the API's contract.
- **A malformed identifier as a 400 wherever it stands.** Rejected by the user: the channel would repeat a check the command already makes, and the client would not learn which property is wrong.
- **Symfony's own problem normalizer.** Rejected: it writes RFC 7807 fields from the HTTP exception and knows neither the failure codes nor the form of the violations.
