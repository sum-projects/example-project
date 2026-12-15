---
paths:
  - "tests/**"
---

# Tests

Digest for these paths. The binding text is `docs/06-quality-standards.md` ("Testing strategy").

- Each suite mirrors `src/`: `tests/Unit/<Module>/Domain`, `tests/Integration/<Module>/Infrastructure`, `tests/Functional/<Module>`, `tests/Functional/Delivery/<Channel>`.
- **Unit:** Domain without the kernel and without mocks; handlers with in-memory repositories and a fixed clock.
- `tests/Fixture/` holds the test-only messages, handlers and aggregate that stand in for a module; `tests/Support/` holds helpers shared by tests, such as the rollback trait. Fixtures are registered in `config/services_test.yaml` and `config/packages/test/` (ADR 0017) and are reached through the buses, never fetched from the container.
- **Integration:** adapters against real PostgreSQL and the real backing services through the kernel. A test that writes to the database uses the rollback trait; what it puts on the broker or into the cache it removes itself.
- Messaging is real in the `test` environment: the outbox table in `app_test` and the broker in the virtual host `app_test`. There is no in-memory transport and no worker runs. A use-case test stops at the outbox and asserts on its rows; a consumer test hands the event to the event bus as received from the module's queue; only tests of the asynchronous leg run the relay and a consumer in-process, for a bounded number of messages.
- Elasticsearch is real, under the alias `crm_test_sales_deals`. A test that uses an index recreates it before it starts, because deleted documents leave version tombstones, and refreshes it before it reads. A list served by a projection is fed by handing `DealProjectionDue` to the event bus as received from `sales`.
- **Functional, module:** dispatch the commands and queries from the module's `Contracts` on the bus, without HTTP. This is where a module's behaviour is proven.
- **Functional, channel:** thin. One happy path and the main error path per endpoint: routing, status, headers, body shape, problem details. Business rules are not re-tested here.
- `ApiTestCase` sends a token signed by `tests/Support/Security/TestTokens` with every request unless the test asks for none. In the `test` environment the discovery transport is the fixture `TestIdentityProvider` (`config/services_test.yaml`). Only one test asks Keycloak for a real token, with the real clock (`self::mockTime(false)`); the client secret reaches PHPUnit through `make test` (ADR 0034).
- Name tests after behaviour: `test_a_lead_without_owner_cannot_be_marked_contacted`.
- Build data with builders or object mothers. Mock only ports at the edge of the system; never a domain object.
- Never weaken an assertion or skip a test to get a suite green. A failing test that shows a defect in `src/` is a result to report.
- A bug fix starts with a failing test.
