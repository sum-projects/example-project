# Domain model

## Ubiquitous language

| Term | Meaning |
| --- | --- |
| Lead | A person who showed interest and has not yet been confirmed as a sales opportunity |
| Source | Where the lead came from: `website`, `referral`, `event`, `cold_call`, `other` |
| Owner | The sales representative responsible for a lead or a deal |
| Contact (verb) | Record that the owner reached the lead for the first time |
| Qualify | Confirm the lead is a real opportunity and estimate its value |
| Disqualify | Close the lead as not worth pursuing, with a reason |
| Convert | Close a qualified lead by turning it into a customer with an open deal |
| Customer | A person or company the team is selling to, or has sold to |
| Deal | One sales opportunity with a customer, with a value and a stage |
| Stage | A deal's position in the pipeline |
| Win / Lose | Close a deal as successful or unsuccessful |

Code uses exactly these words. If a new concept appears, add it here first.

## Bounded contexts

| Context | Module | Responsibility | Aggregate |
| --- | --- | --- | --- |
| Lead management | `Leads` | The lead lifecycle up to conversion | `Lead` |
| Customer registry | `Customers` | Who the customers are | `Customer` |
| Sales pipeline | `Sales` | Deals and their progress | `Deal` |

Context map: `Leads` is upstream of `Customers` and `Sales`. Both consume the `LeadConverted` integration event published by `Leads` and translate it into their own model. No context reads another context's tables or classes; what one context may see of another is its `Contracts` (see the [architecture document](03-architecture.md#contracts)).

```
Leads ──LeadConverted──► Customers   (registers a customer)
      └─LeadConverted──► Sales       (opens a deal)
```

`Sales` stores only the `CustomerId` and never loads a `Customer`.

## Shared kernel

Kept minimal, in `Shared\Domain`:

- `AggregateRoot`: the base class of every aggregate. It records domain events and releases them. It declares no constructor, because the ORM hydrates an aggregate without calling one; the default of its property starts the recording
- `DomainEvent`: the interface of every domain event, with one read-only property, `occurredAt`
- `Identifier`: the base class of every identifier. Built from a string, accepts only a UUID v7; identifiers of two different classes are never equal. Each aggregate has an identifier class of its own, so one identifier cannot be passed where another is expected. It converts to its string, which the ORM needs to keep track of an aggregate
- `Email`: trimmed and normalised to lower case, validated; ASCII only, no quoted local part
- `Money`: integer amount in minor units plus a `Currency`; immutable; arithmetic and comparison only within one currency. The amount may be zero or negative: an aggregate that needs a positive value checks it
- `Currency`: enum of the active ISO 4217 currencies, without funds, precious metals and other special codes. The list is ISO 4217 List One, published on 2026-09-17 by SIX (`https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/lists/list-one.xml`)
- `SalesRepId`: identifier of a sales representative
- `Clock`: interface for the current time, in UTC
- Failure types, in `Shared\Domain\Failure`: the base exceptions that every domain exception extends, each carrying a stable code (see [error handling](03-architecture.md#error-handling))

The reasoning behind the value objects is in [ADR 0019](adr/0019-value-objects-of-the-shared-kernel.md).

How an aggregate records events:

| Member | Visibility | Behaviour |
| --- | --- | --- |
| `record(DomainEvent $event): void` | protected, final | Appends the event. Called by the aggregate's own methods, after the state change |
| `releaseEvents(): list<DomainEvent>` | public, final | Returns the events recorded since the last release, in the order they were recorded, and forgets them. A second call returns an empty list |

An aggregate never publishes. The command pipeline releases the events of the aggregate a command changed and publishes them inside the command's transaction (see the [write side](03-architecture.md#write-side)). A domain event is a `final readonly` class made of value objects; it takes `occurredAt` from the `Clock` the aggregate's method received.

The failure types:

| Type | A domain exception extends it when |
| --- | --- |
| `NotFound` | The aggregate that was asked for does not exist |
| `Conflict` | The operation is not allowed in the aggregate's current state, or breaks a uniqueness rule |
| `InvalidValue` | A value that was given breaks a rule: an estimated value of zero, an empty reason |

All three extend `Failure`, which carries the stable code as `failureCode`: lower-case words joined by hyphens, such as `lead-not-qualified`. A failure is built through a named constructor of the concrete exception.

The value objects of the shared kernel raise these, all of them an `InvalidValue`:

| Exception | Code | Raised when |
| --- | --- | --- |
| `InvalidIdentifier` | `invalid-identifier` | The string is not a UUID v7 |
| `InvalidEmail` | `invalid-email` | The string is not an email address that `Email` accepts |
| `UnknownCurrency` | `unknown-currency` | The code is not in `Currency` |
| `CurrencyMismatch` | `currency-mismatch` | Two currencies meet in one operation on `Money` |

## Leads context

### Lead (aggregate root)

State: `LeadId`, `PersonName` (first and last name), `Email`, optional `CompanyName`, `LeadSource`, `LeadStatus`, optional owner `SalesRepId`, optional estimated value `Money`, optional `DisqualificationReason`, `createdAt` and `updatedAt`.

`createdAt` is the time of the capture. `updatedAt` starts equal to it and moves with every operation that records an event; a no-op leaves it alone. Both come from the `Clock` and are the `occurredAt` of the event. They are stored to the second.

The value objects of the module:

| Value object | Rule | Exception and code |
| --- | --- | --- |
| `LeadId`, `CustomerId`, `DealId` | A UUID v7, see `Identifier`. The last two name aggregates of other modules; `Leads` has classes of its own for them | `InvalidIdentifier`, `invalid-identifier` |
| `PersonName` | First and last name: surrounding whitespace is trimmed, 1 to 100 characters each, no control characters | `InvalidPersonName`, `invalid-person-name` |
| `CompanyName` | Trimmed, 1 to 200 characters, no control characters. A lead without a company has no `CompanyName`, never an empty one | `InvalidCompanyName`, `invalid-company-name` |
| `DisqualificationReason` | Trimmed, 1 to 500 characters, no control characters except tab and line breaks | `InvalidDisqualificationReason`, `invalid-disqualification-reason` |
| `LeadSource` | One of the values in the ubiquitous language | `UnknownLeadSource`, `unknown-lead-source` |

Trimming removes what Unicode calls whitespace, and a NUL character at either end (`mb_trim`). A length is counted in characters, not bytes. Text that is not valid UTF-8 is refused, and the encoding is checked before the trimming, because `mb_trim` replaces bytes that are not UTF-8 with question marks.

Status transitions:

| From | Operation | To |
| --- | --- | --- |
| (none) | `capture` | `New` |
| `New` | `markContacted` | `Contacted` |
| `Contacted` | `qualify` | `Qualified` |
| `New`, `Contacted`, `Qualified` | `disqualify` | `Disqualified` |
| `Qualified` | `convert` | `Converted` |

`assignOwner` is allowed in any non-terminal status and does not change the status.

Invariants:

1. `Converted` and `Disqualified` are terminal: no operation is allowed afterwards, not even assigning the owner the lead already has.
2. A lead can be marked contacted only if it has an owner.
3. Qualifying requires an estimated value greater than zero.
4. Disqualifying requires a non-empty reason (at most 500 characters).
5. Only a `Qualified` lead can be converted.
6. Assigning the current owner again is a no-op and records no event.
7. No two non-terminal leads share an email address. This is a set-based rule, so it is checked by the domain service `UniqueLeadEmailSpecification` (interface in Domain, implementation in Infrastructure), which `Lead::capture` takes as an argument, and backed by a partial unique index. Two captures that run at the same time both pass the check; the index stops the second one, which fails exactly as if the check had refused it ([ADR 0020](adr/0020-unique-index-violations-become-domain-failures.md)).

An assigned owner and an estimated value are never removed, and the only way to `Qualified` leads through both (`markContacted` needs the owner, `qualify` sets the value). A `Qualified` lead therefore always has both, which `convert` relies on.

Any violated transition throws a domain exception that names the rule:

| Exception | Type | Code | Raised when |
| --- | --- | --- | --- |
| `LeadNotFound` | `NotFound` | `lead-not-found` | No lead has the identifier |
| `LeadEmailAlreadyTaken` | `Conflict` | `lead-email-already-taken` | Another non-terminal lead has the email address |
| `LeadAlreadyClosed` | `Conflict` | `lead-already-closed` | Any operation on a `Converted` or `Disqualified` lead |
| `LeadNotNew` | `Conflict` | `lead-not-new` | `markContacted` on a `Contacted` or `Qualified` lead |
| `LeadHasNoOwner` | `Conflict` | `lead-has-no-owner` | `markContacted` on a `New` lead without an owner |
| `LeadNotContacted` | `Conflict` | `lead-not-contacted` | `qualify` on a `New` or `Qualified` lead |
| `LeadNotQualified` | `Conflict` | `lead-not-qualified` | `convert` on a `New` or `Contacted` lead |
| `EstimatedValueNotPositive` | `InvalidValue` | `estimated-value-not-positive` | `qualify` with an amount of zero or less |

When several rules are broken at once, the first in this order is reported: the lead is closed, its status is wrong, it has no owner, the value is wrong. No message contains personal data: messages reach the log and the client.

The domain events. Each also carries `leadId` and `occurredAt`:

| Event | Further payload |
| --- | --- |
| `LeadCaptured` | `name`, `email`, optional `companyName`, `source` |
| `LeadOwnerAssigned` | `ownerId` |
| `LeadContacted` | |
| `LeadQualified` | `estimatedValue` |
| `LeadDisqualified` | `reason` |
| `LeadConverted` | `customerId`, `dealId`, `name`, `email`, optional `companyName`, `ownerId`, `estimatedValue` |

`LeadConverted` carries everything the integration event needs, so nothing is loaded to build one from the other.

### Conversion

`Lead::convert(CustomerId, DealId, Clock)` receives the identifiers of the customer and the deal that will be created. They are generated by the application before the command is dispatched and are carried by the event, which makes downstream handling idempotent and lets the API return them immediately. The lead itself does not keep them: the customer and the deal know the lead they came from.

## Customers context

### Customer (aggregate root)

State: `CustomerId`, `PersonName`, `Email`, optional `CompanyName`, `CustomerStatus` (`Active`, `Archived`), origin `LeadId`, timestamps.

Operations: `registerFromLead` (factory), `archive`.

Invariants:

1. A customer is always registered with a name and an email.
2. Archiving an archived customer is rejected.

Domain events: `CustomerRegistered`, `CustomerArchived`.

## Sales context

### Deal (aggregate root)

State: `DealId`, `CustomerId`, title, value `Money`, `DealStage`, owner `SalesRepId`, optional `LossReason`, timestamps including `closedAt`.

Stages: `Discovery` → `Proposal` → `Negotiation` → `Won`, and `Lost` from any open stage.

| From | Operation | To |
| --- | --- | --- |
| (none) | `open` | `Discovery` |
| `Discovery` | `advance` | `Proposal` |
| `Proposal` | `advance` | `Negotiation` |
| `Negotiation` | `win` | `Won` |
| `Discovery`, `Proposal`, `Negotiation` | `lose` | `Lost` |

Invariants:

1. A deal's value is greater than zero.
2. `advance` moves exactly one stage forward; stages cannot be skipped or reversed.
3. Only a deal in `Negotiation` can be won.
4. Losing requires a non-empty reason.
5. `Won` and `Lost` are terminal.
6. The value can be changed only while the deal is open, and only within the same currency.

Domain events: `DealOpened`, `DealAdvanced`, `DealValueChanged`, `DealWon`, `DealLost`.

## Integration events

Integration events are the published language between contexts. They are separate classes from domain events, live in the publishing module's `Contracts\Event` namespace, contain only scalars, and are versioned by class name.

Outside PHP an event is known by its name, `<module>.<event>.v<version>` in lower-case snake case. The name follows from the class name when the event is introduced and never changes afterwards; it is the routing key on the broker and the `type` of the message (see [communication between modules](03-architecture.md#communication-between-modules)).

| Event | Name | Published by | Payload | Consumers |
| --- | --- | --- | --- | --- |
| `LeadConvertedV1` | `leads.lead_converted.v1` | Leads | `leadId`, `customerId`, `dealId`, `firstName`, `lastName`, `email`, `companyName`, `ownerId`, `estimatedValueAmount`, `estimatedValueCurrency`, `occurredAt` | Customers: register customer. Sales: open deal |

Consumers are idempotent: handling the same event twice finds the aggregate already created under the carried identifier and does nothing. Delivery is at-least-once and unordered, so a consumer also never assumes that an earlier event was handled first.

The deal's title defaults to `"<company or full name> - initial deal"`.

## Modelling rules

- Aggregates reference other aggregates by identifier only.
- One transaction changes one aggregate. Anything that spans aggregates is eventually consistent and driven by events.
- Value objects are immutable, self-validating, and compared by value.
- Enums model closed sets (`LeadStatus`, `LeadSource`, `DealStage`, `CustomerStatus`); transition rules belong to the aggregate or the enum, never to handlers.
- Time comes from `Clock`; the domain never calls `new DateTimeImmutable()` for "now".
