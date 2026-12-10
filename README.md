# CRM API: Symfony, CQRS and DDD showcase

A small CRM REST API that takes a sales lead from first contact to a won or lost deal. The business scope is deliberately modest; the point of the project is to show how it is built:

- Domain-Driven Design with three bounded contexts in a modular monolith
- CQRS on Symfony Messenger with a transactional outbox between modules
- A fully Dockerized development environment
- A strict quality gate: PHPStan at max level, Deptrac architecture rules, mutation testing
- AI-assisted development with a team of specialised Claude Code agents, each running on the model tier that fits its job

## Status

Early implementation. The design is complete; milestones M1, M1b and M2 are done. In place are the Docker environment, the Symfony skeleton with Doctrine, the quality tooling, the three buses with their middleware, the transactional outbox with its relay and RabbitMQ, Redis, Elasticsearch, observability, a health endpoint that reports every backing service, and the shared kernel with its value objects. No module exists yet; the rest follows the [roadmap](docs/08-roadmap.md).

## Getting started

Requirements: Docker with Compose, and GNU Make.

```
make up        # build and start the stack
make install   # install Composer dependencies
make migrate   # run the database migrations
make qa        # run the quality gate
```

`make up` starts these Compose services: `php` (the application), `relay` (moves integration events from the outbox to RabbitMQ), `database` (PostgreSQL), `rabbitmq`, `redis` and `elasticsearch`. `make up-observability` starts them together with the telemetry stack (`alloy`, `tempo`, `prometheus`, `loki`, `grafana`) and switches trace export on.

| What | Where |
| --- | --- |
| The application | https://localhost |
| Health check | https://localhost/health |
| RabbitMQ management interface | http://localhost:15672 (user `app`) |
| Grafana, after `make up-observability` | http://localhost:3000 |

The certificate is issued by Caddy's local authority, so the browser asks for confirmation once. `make help` lists the available targets and `make down` stops the stack, the telemetry services included.

## Documentation

Start with the [documentation index](docs/README.md).
