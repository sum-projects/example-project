# 0017. Test-only wiring lives in the application's test configuration

Status: Accepted (2026-11-15)

## Context

The buses, the outbox and the relay are built before any module exists. Proving them needs messages, handlers, an aggregate and a consumer that belong to no module, and they must be real services: Messenger finds its handlers when the container is built, so a test cannot add one afterwards.

[ADR 0008](0008-module-owned-schema-migrations-and-configuration.md) lets every top-level directory of `src/` wire itself, with exact file names, and puts a setting for one environment under `when@<env>` inside the file. A test checks that a `config/` directory under `src/` holds no other file. Followed literally, test fixtures would be registered under `when@test` in `src/Shared/config/services.yaml`, and production configuration would point into `tests/`.

## Decision

Test fixtures and test doubles live in `tests/Fixture/`, in the namespace `App\Tests\Fixture`, outside the three suites. They reach the container through the application's own test configuration, which the kernel loads only in the `test` environment:

| File | Holds |
| --- | --- |
| `config/services_test.yaml` | The fixture services, autowired and autoconfigured like a module's, so they join the buses through the same marker interfaces |
| `config/packages/test/*.yaml` | Bundle configuration that only fixtures need, such as the transport of the fixture consumer |
| `config/packages/test/after/*.yaml` | Bundle configuration that overrides a value of `src/*/config/packages/`, such as shorter retry pauses. The kernel reads `config/packages/test/` before those files, so `services_test.yaml` imports this directory afterwards |

These files add nothing from `src/` to the container. They may make a service public, or put a double from `tests/` in place of a port at the edge of the system, such as the sender to the broker or the tracer. No file under `src/` refers to `tests/`. The rule for module configuration is unchanged: a module still has no `services_test.yaml` and no `packages/test/`.

The fixtures follow the conventions of a module where the wiring depends on them. A fixture consumer is bound to a transport named `tests`, by the same rule that binds a module's consumer to its own queue ([ADR 0012](0012-rabbitmq-behind-the-outbox.md)), and a fixture integration event is registered under a name that starts with `tests.` ([ADR 0013](0013-wire-format-of-integration-events.md)).

The test-only wiring is written by the `test-engineer` together with the fixtures it registers.

## Consequences

- The fixtures take the same path into the container as a module's classes, so the tests of the buses also prove the wiring that modules will rely on.
- `src/` stays free of test code and of references to it. The production image, which has no `tests/`, never loads these files.
- The application's `config/` is no longer free of service definitions in every environment. In `test` it holds the fixtures, and only them.
- PHPStan reads the container of the `dev` environment, where the fixtures do not exist. Tests therefore reach a fixture through the buses, not by fetching it from the container.
- When the first module exists, its own tests prove the same paths. The fixtures stay as the tests of the shared kernel.

## Alternatives considered

- **`when@test` in `src/Shared/config/services.yaml`.** Rejected: it follows the letter of the module configuration rule and makes production configuration depend on the `tests/` directory.
- **A kernel subclass for tests.** Rejected: the tests would run against a different kernel than the one they are meant to prove, and the kernel class is final.
- **Building a bus by hand in each test.** Rejected: it tests the middleware and skips the wiring, which is the part most likely to break.
- **A fixture module under `src/`.** Rejected: test code in the production tree, and a module that is not a bounded context.
