---
paths:
  - "src/Delivery/**"
  - "src/*/UserInterface/**"
---

# Entry points

Digest for these paths. The binding text is `docs/03-architecture.md` ("Entry points"), `docs/04-api.md` and ADR 0006.

Before adding an entry point, place it with the selection rule (**E1**): several modules or a client-facing channel means `src/Delivery/<Channel>/`; a technical adapter of one module means `src/<Module>/UserInterface/`; a technical entry point of no module means `src/Shared/UserInterface/`; no clear fit means asking the user.

In the delivery layer, all invariants:

- **E2.** Of a module, import only `Contracts\Command` and `Contracts\Query`. Never its `Application`, `Domain`, `Infrastructure`, facade or events. Besides that: `App\Shared\Domain`, `App\Shared\Application`, `App\Shared\UserInterface\Http\Response` (ADR 0026) and vendor code; no Doctrine.
- **E3.** No business logic: only the shape of the input, coarse-grained authorization, mapping and composition.
- **E4.** One endpoint dispatches at most one command. A write that spans modules is done by events or by a process manager inside a module.
- **E5.** Compose reads only by identifier and in batches.
- **E6.** A list that filters, sorts or paginates over several modules needs a read model in one module.
- **E7.** A mapper here turns contract DTOs into the channel's response. A module never knows the response shape.

Authentication belongs to the channel (E3): every route under `/api/v1/` needs a bearer token, checked by the firewall in `src/Delivery/config/packages/security.yaml`; `/health` and `/api/doc.json` stay public. A controller never reads the authenticated user to fill a command (ADR 0034).

In a module's `UserInterface`: import the module's own `Application`, `Contracts\Command` and `Contracts\Query`, never its `Domain` or `Infrastructure`. A module's maintenance command, such as `sales:deals:reindex` in `Cli/`, reaches its `Infrastructure` only through an `Application` port.

In the delivery layer and in a module's `UserInterface`, an entry point runs a use case:

- A controller is invokable, one per endpoint: build the command or query, dispatch it on the bus (`dispatch($command)`, `ask($query, Result::class)`), and return a response DTO (answered 200) or a `JsonReply` (`ok`, `created`, `accepted`, `noContent`, `withStatus`). Never build a `Response` by hand; `RenderControllerResultAsJson` renders both (ADR 0026). No repository access and no `try`/`catch`; failures are converted centrally by the channel, which recognises them by the shared failure types (`NotFound`, `Conflict`, `InvalidValue`, `ValidationFailed`) and never by a module's exception class.
- Identifiers of new resources are generated here, before the command is dispatched, by the `UuidFactory` port (ADR 0005, ADR 0027).
- Constraints on what a command accepts are declared on the command, not repeated on the request DTO.

In a channel: `src/Delivery/<Channel>/<Resource>/` holds `Controller/`, `Request/` and `Response/`. A response DTO is a `readonly` class made from the contract DTO by a named constructor (`LeadResponse::fromView`). The channel's shared pieces live beside the resources: `ProblemDetails/`, `Resource/` (path identifiers, the created-resource body, the money DTOs), `OpenApi/` (its attributes), `Security/` (the authenticated user, its provider, the 401 challenge, the redaction of the token and the demotion of a refused token in logs; ADR 0034).

In the `Api` channel every endpoint is described for OpenAPI (ADR 0025): `OA\Get`/`OA\Post` with a summary and a tag, an `OA\Response` for each success and a `ProblemResponse` for each problem it can answer, `ResourceIdInPath` for `{id}`, `#[UnauthorizedResponse]` on every endpoint, and `OA\Property` on its DTOs restating the rules of the command (lengths, enums, `UuidV7::PATTERN`, `Uuid::PATTERN` for an `ownerId`). The channel tests validate every exchange against the description; `make api-fuzz` fuzzes it.

In `src/Shared/UserInterface`: technical entry points of no module, such as the health endpoint in `Http/` and the broker topology and search setup commands in `Cli/`. There is no use case to dispatch; they call the technical adapters in `Shared\Infrastructure` directly and hold no business logic.

Everywhere: no client of a backing service is named here, Messenger included (ADR 0018). A technical entry point that needs one calls a class in `Infrastructure`; caching goes through the cache contracts.

Everywhere: routes are imported in the owning directory's `config/routes.yaml`, where a channel sets its prefix. Without that file the controllers answer 404.
