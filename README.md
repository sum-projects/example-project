# CRM API: Symfony, CQRS and DDD showcase

A small CRM REST API that takes a sales lead from first contact to a won or lost deal. The business scope is deliberately modest; the point of the project is to show how it is built:

- Domain-Driven Design with three bounded contexts in a modular monolith
- CQRS on Symfony Messenger with a transactional outbox between modules
- A fully Dockerized development environment
- A strict quality gate: ECS coding standard, PHPStan at max level, Deptrac architecture rules, mutation testing, API fuzzing
- AI-assisted development with a team of specialised Claude Code agents, each running on the model tier that fits its job

## Status

Every milestone of the [roadmap](docs/08-roadmap.md), M1 to M6, is done. In place are the Docker environment, the Symfony skeleton with Doctrine, the quality tooling, the three buses with their middleware, the transactional outbox with its relay and RabbitMQ, Redis, Elasticsearch, observability, a health endpoint that reports every backing service, the shared kernel with its value objects, and the first module, `Leads`, with its REST endpoints: a lead can be captured, assigned, contacted, qualified, disqualified and converted. Converting a lead publishes the first integration event, and the second module, `Customers`, registers a customer from it and exposes it through its own endpoints. The third module, `Sales`, opens a deal from the same event and exposes the pipeline through its endpoints: a deal can be listed (from an Elasticsearch projection of the deals), advanced, changed in value, won and lost. The hardening of M6 gives a production image configured only by its environment, credentials and TLS for every backing service, OIDC authentication of the API with Keycloak, and a mutation score at the threshold in every module.

## Getting started

Requirements: Docker Engine 26 or newer with Compose (the stack mounts subpaths of volumes), and GNU Make.

```
make up        # build and start the stack
make install   # install Composer dependencies
make migrate   # run the database migrations
make qa        # run the quality gate
make api-fuzz  # fuzz the API from its OpenAPI description (needs the running stack)
make prod-check  # build the production image and check it against the running stack
```

`make up` starts these Compose services: `php` (the application), `relay` (moves integration events from the outbox to RabbitMQ), `worker` (runs the handlers of the modules' queues), `database` (PostgreSQL), `rabbitmq`, `redis` and `elasticsearch`. `make up-observability` starts them together with the telemetry stack (`alloy`, `tempo`, `prometheus`, `loki`, `grafana`) and switches trace export on.

| What | Where |
| --- | --- |
| The application | https://localhost |
| The REST API, described in the [API document](docs/04-api.md) | https://localhost/api/v1 |
| The OpenAPI description | https://localhost/api/doc.json |
| Swagger UI (development) | https://localhost/api/doc |
| Health check | https://localhost/health |
| RabbitMQ management interface | https://localhost:15671 (user `app`; trust `docker/local/ca.crt`, the password is `RABBITMQ_PASSWORD` in `docker/local/credentials.env`) |
| Grafana, after `make up-observability` | http://localhost:3000 |

The certificate is issued by Caddy's local authority, so the browser asks for confirmation once. `make help` lists the available targets and `make down` stops the stack, the telemetry services included.

## Documentation

Start with the [documentation index](docs/README.md).
