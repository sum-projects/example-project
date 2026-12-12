# 0029. Consumers are idempotent through the carried identifier

Status: Accepted (2026-12-12)

## Context

I4 requires every consumer of an integration event to be idempotent. The relay may publish an event twice, the broker may deliver it twice, and an operator may retry a message from the failure transport. [ADR 0013](0013-wire-format-of-integration-events.md) already settled that the message's `id` identifies a delivery and that consumers stay idempotent through the identifiers the event carries. It left open how. `Customers` is the first consumer: on `LeadConvertedV1` it registers a customer under the `customerId` that `Leads` generated before the conversion. `Sales` will open a deal under `dealId` in the same way.

A consumer runs in the `worker`, outside any transaction. The handler of the integration event dispatches a command, which gets a transaction of its own. Two copies of one event can be handled at the same time by two workers.

## Decision

- The consumer's handler of the integration event only translates the event into a private command of the module and dispatches it.
- The command's handler asks the repository whether an aggregate with the carried identifier exists, through an existence check that loads nothing (`exists(CustomerId): bool`), and returns without a change when it does. The check runs in the command's transaction. It is a guard against a repeated message and not a business rule, so it is the one condition a handler holds and the aggregate does not.
- Two copies handled at the same time both pass the check, and the table's primary key stops the second write. The module names that violation in its `UniqueIndexFailures` ([ADR 0020](0020-unique-index-violations-become-domain-failures.md)) as a `Conflict` of its own, `CustomerAlreadyRegistered` with the code `customer-already-registered` in `Customers`, under the index name PostgreSQL gives the key, `customer_pkey`. The consumer retries the message as it retries any failure, and the retry finds the aggregate and does nothing.
- A repeated message never changes an existing aggregate.
- The aggregate's `createdAt` is the time the consumer handles the event, from its own `Clock`, not the event's `occurredAt`: the aggregate records when it came into being in its own context, as every aggregate does.

## Consequences

- No table of handled messages and no lock. A repeated message costs one read.
- A race between two copies costs one retry, about a second, and a warning in the worker's log that names the failure instead of a database error.
- The name of the primary key is part of the code. The module's integration test of its unique indexes (ADR 0020) compares the registered names with the database including the primary key, which the test of `Leads` leaves out because `Leads` registers none. PostgreSQL names the key `<table>_pkey` without the schema, and a unique-index failure is recognised by that name alone, so the name is unique only while no two modules have a table of the same name. Nothing enforces that: a module that adds a table whose name another module already uses names its primary key explicitly in its mapping.
- The handler of the command is idempotent on its own, so the unit test that handles the same event twice proves it through the command handler.
- An identifier reused for a different fact, which only a defect upstream could cause, is taken for a repeated message: the second aggregate is not created and nothing reports it. The publisher generates each identifier once, as a UUID v7, so this is accepted.

## Alternatives considered

- **An inbox table of the `id`s of handled messages, per module.** Rejected: one more table and one more write in every consumer for what the carried identifier already gives, and ADR 0013 ties idempotency to the business identifiers.
- **The existence check in the handler of the integration event, before the dispatch.** Rejected: the check would run outside the transaction that writes, and the command would not be idempotent on its own.
- **Catching the conflict in the handler of the integration event and returning.** Rejected: a `try`/`catch` for a rare race, where the ordinary retry reaches the same state through the ordinary path.
- **Leaving the violation of the primary key unnamed.** The retry would resolve it all the same, but it would be reported as an unexpected error, which ADR 0020 keeps for a violation nobody expected. This one is expected.
- **Updating the existing aggregate from the repeated message.** Rejected: the event is a fact that was already applied, and an update would undo later changes, such as archiving.
- **`createdAt` taken from the event's `occurredAt`.** Rejected: the aggregate would carry a time its own context did not observe, and its events would take their `occurredAt` from somewhere other than the `Clock`. The cost of the decision: a message retried from the failure transport days later gives a customer that sorts as the newest.
