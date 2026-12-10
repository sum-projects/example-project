# 0016. Observability with OpenTelemetry, instrumented by hand, and a Grafana stack on demand

Status: Accepted (2026-11-15)

## Context

The application wrote no structured logs, exposed no metrics and produced no traces. On 2026-11-14 the user decided on full observability: structured logs, metrics and traces with OpenTelemetry, shown in Grafana with Loki, Prometheus and Tempo. One trace is to follow a request along the whole asynchronous path: HTTP request, command bus, outbox, relay, RabbitMQ, consumer. The Grafana stack runs under its own Compose profile, and the application and every test must work with no telemetry backend present.

Open were how the code is instrumented, how the trace survives the outbox and the broker, how telemetry is collected, and how it stays off by default. The project tracks the newest PHP and Symfony, which the `opentelemetry` PHP extension and its instrumentation packages may not support yet. `Domain`, `Application` and `Contracts` name no vendor code.

## Decision

**Instrumentation is manual and lives in `App\Shared\Infrastructure\Telemetry`**, written against the OpenTelemetry API. Spans are created at the seams the project owns:

| Seam | Span | Mechanism |
| --- | --- | --- |
| HTTP request | Server span per request, named by method and route; continues an incoming `traceparent`; `/health` is not traced | Kernel event subscriber |
| Each bus | `command <Name>`, `query <Name>`, `event <Name>` | Bus middleware, first in the pipeline |
| Outbox | `store <event name>`, a producer span, when an integration event is published | Bus middleware on `event.bus` |
| Relay | `relay <event name>` for the row taken from the outbox, and under it `publish <event name>` to the broker | Bus middleware and the relay middleware |
| Consumer | `process <event name>` for a message taken from a module's queue | Bus middleware on `event.bus` |
| Database | Client span per statement, with the statement text and never its parameter values | DBAL driver middleware |
| Outgoing HTTP | Client span per Elasticsearch request | Decorator around the HTTP client the Elasticsearch client uses |

The `opentelemetry` extension and the auto-instrumentation packages are not installed.

**Propagation.** The trace context travels with the message as the W3C headers `traceparent` and `tracestate` ([ADR 0013](0013-wire-format-of-integration-events.md)). Each hop that sends writes its own span into them and each hop that receives continues from them, so the outbox row and the broker message both carry the context, and the consumer's span is a descendant of the HTTP request's.

**Logs.** Monolog writes one JSON object per record to stderr, in every environment except `test`. A processor adds `trace_id` and `span_id` of the active span. The project defines no channel of its own; it uses those of the framework and its bundles.

**Metrics.** Nothing is measured inside PHP. Prometheus-format metrics are scraped from FrankenPHP and Caddy, from RabbitMQ and, through an exporter, from PostgreSQL. Rate, error and duration figures for requests, commands, queries and consumers are derived from the spans by the collector.

**Pipeline.** One collector, Grafana Alloy, receives OTLP from the application, over HTTP and encoded as protobuf, scrapes the metrics, and tails the containers' logs. It forwards traces to Tempo, metrics to Prometheus and logs to Loki. Grafana is provisioned from files: the three data sources, linked so that a log line opens its trace and a trace its logs, and a platform overview dashboard. The five services belong to the Compose profile `observability`.

**Docker socket.** The collector finds the containers and reads their logs through the Docker socket, which is mounted read-only into its container. The user accepted this access on 2026-11-15, for this development-only profile and for nothing else.

**Off by default.** The standard variable `OTEL_SDK_DISABLED` is `true` unless the stack is started with `make up-observability`. With it the tracer does nothing: no exporter is created and no connection is attempted. The test suite forces it to `true` whatever the container's environment says. Logs go to stderr either way.

**Failures in spans.** A failed span carries the exception's class and, for a database error, its SQLSTATE, and never the message: PostgreSQL puts the values of a row into it. The log keeps the message under the same trace identifier.

**Static access.** The OpenTelemetry API keeps the active span in ambient, static context. Reading it is allowed inside `Shared\Infrastructure\Telemetry` and nowhere else, as the one exception to the coding rule against static service access. To keep the exception where it is, no other namespace of the project may name the OpenTelemetry API or SDK at all, and Deptrac checks that. Code elsewhere that needs a span asks a class in `Telemetry` for it.

## Consequences

- The path the user asked for crosses the project's own buses, outbox and wire format, which no instrumentation library knows. Written by hand, its spans have names the project chose and tests that assert them with an in-memory exporter.
- No C extension stands between the project and a new PHP release. The price is code to own: a subscriber, a few middleware and decorators.
- Libraries are traced only where the project wrapped them. Cache calls to Redis are not traced; a new outgoing client needs its own decorator.
- Metrics depend on the profile being up, and the derived figures on traces being sampled in full, which they are in development. Sampling in production would need metrics of their own.
- The Docker socket gives the collector's container access to the Docker daemon. The read-only mount protects the socket file; it does not limit what can be asked of the daemon through it. That is acceptable on a developer's machine and in no deployment: the profile must not be copied into one.
- A module that wants a span of its own cannot create it with the OpenTelemetry API. It needs a class in `Shared\Infrastructure\Telemetry` that offers it, which does not exist until the first module asks.
- Telemetry that is off costs a few calls into objects that do nothing. CI and tests need no backend.
- Spans are exported at the end of each request, console command and worker message.

## Alternatives considered

- **Auto-instrumentation with the `opentelemetry` extension as the primary approach.** Rejected: broader library coverage for less code, but it depends on an extension and on packages keeping up with the newest PHP and Symfony, it cannot follow the project's outbox and wire format, and combined with manual spans at the same seams it would record everything twice. It can be reconsidered for library-level spans with a new ADR.
- **OpenTelemetry metrics from PHP.** Rejected for now: every request would export its own deltas, which needs aggregation in the collector for figures the spans already give.
- **Logs sent over OTLP instead of stderr.** Rejected: logs would depend on the telemetry backend, and the logs of Caddy, PostgreSQL and RabbitMQ would not arrive. It would avoid the Docker socket; the user accepted the socket for a profile that never leaves a developer's machine.
- **OTLP as JSON.** Not chosen: it needs no protobuf runtime, but protobuf is the encoding every collector accepts by default, and the user approved the package.
- **Separate agents: Prometheus scraping by itself, a log shipper, Tempo receiving OTLP directly.** Rejected: three configurations to keep in step instead of one.
- **The observability services in the default stack.** Rejected by the user's decision: `make up` and CI stay light.
- **The SDK configured through its global, static registration.** Rejected: the tracer provider is a container service like any other, which a test replaces with an in-memory one.
