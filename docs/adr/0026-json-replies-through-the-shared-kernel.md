# 0026. JSON replies of every HTTP entry point through the shared kernel

Status: Accepted (2026-12-11). Changes the dependency rules under L2, an Invariant, with the user's approval of 2026-12-11.

## Context

Every controller of the `Api` channel built its answer itself with `new JsonApiResponse(...)`, a response class of the channel, and so stated the status and the headers in its body. The response class belonged to the channel, so the health endpoint, which lives in `Shared\UserInterface`, could not use it: the application had more than one way of writing a JSON answer.

The channel's directory was also flat: the controllers sat beside the response mapper in `src/Delivery/Api/Leads/`, and the problem details, the path identifier and the response class beside each other in `src/Delivery/Api/`.

The dependency rules let the delivery layer use `Shared\Domain`, `Shared\Application` and vendor code, and nothing of `Shared\UserInterface`, which holds the technical entry points.

## Decision

**A reply is a value, rendered in one place.** `src/Shared/UserInterface/Http/Response/` holds:

- `JsonReply`: a body, a status and headers. Named constructors: `ok(body)`, `created(body, location)`, `accepted(body)`, `noContent()`, `withStatus(body, status)`, and `problem(problem, status, headers)` with the content type `application/problem+json`; `withHeader(name, value)` adds a header.
- `JsonReplyRenderer`: turns a `JsonReply` into a `Response` with Symfony's Serializer, as JSON with unescaped slashes and unicode, invalid UTF-8 substituted, and zero fractions preserved.
- `RenderControllerResultAsJson`: a `kernel.view` listener. A controller returns a typed response DTO, answered with 200, or a `JsonReply`; it never builds a `Response` itself.

The problem details listener of the `Api` channel renders its `Problem`, now `JsonSerializable`, through the same renderer. The health endpoint returns a `JsonReply` of a `HealthReport`.

**The layout of a channel.**

```
src/Delivery/Api/
  <Resource>/
    Controller/      one invokable controller per endpoint
    Request/         request DTOs
    Response/        response DTOs
  ProblemDetails/    Problem, ProblemFactory, ProblemDetailsListener
  Resource/          ResourceId and its value resolver, CreatedResourceResponse
  OpenApi/           the channel's OpenAPI attributes (ADR 0025)
```

A response DTO is a `readonly` class made from the contract DTO by a named constructor, such as `LeadResponse::fromView(LeadView)`. That constructor is the mapper of E7. `JsonApiResponse` is gone.

**The dependency rules change.** The delivery layer may depend on `Shared\UserInterface\Http\Response`, and so may the rest of `Shared\UserInterface`. `Shared\UserInterface\Http\Response` depends on vendor code only. `deptrac.php` carves a layer `SharedHttpResponse` out of `SharedUserInterface` for it, so that a channel reaches the replies and not the technical entry points.

## Consequences

- A controller states what it answers in its return type: `LeadResponse`, `LeadListResponse` or `JsonReply`. It names no `Response` and no encoding.
- Every JSON answer of the application's own entry points, a success, a problem or a health report, is encoded with the same options. The OpenAPI description at `/api/doc.json` is answered by NelmioApiDocBundle's own controller.
- The response DTOs are what the Serializer and the OpenAPI description both read, so their public properties are the body.
- The shared kernel holds a piece of HTTP. It has no business logic and no knowledge of a channel, which keeps L3.
- A module's `UserInterface` is not given the layer. No module has an HTTP entry point yet; the first one needs a change to the dependency rules, decided with the user.
- A controller that returns a `Response` never reaches the listener, and one that returns no object is left to the framework, which refuses it. Neither is a pattern of the project.

## Alternatives considered

- **The mechanism inside the channel, in `src/Delivery/Api/Http/`.** Recommended by the orchestrating agent, because it changes no dependency rule. Rejected by the user: one mechanism for every HTTP entry point, the health endpoint included.
- **An injected responder service**, `$this->respond->created(...)`, instead of a view listener. Rejected by the user.
- **`new JsonApiResponse` in every controller.** The previous state. Rejected: each controller built a `Response`, and the mechanism served one channel only.
