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
| Register (a customer) | Record a customer, from a converted lead |
| Archive | Set a customer aside as no longer worked with; the customer stays on record |
| Deal | One sales opportunity with a customer, with a title, a value and a stage |
| Open (a deal) | Record a deal, from a converted lead |
| Stage | A deal's position in the pipeline: `discovery`, `proposal`, `negotiation`, then `won` or `lost` |
| Advance | Move an open deal to the next stage of the pipeline |
| Value | What the deal is expected to bring; it starts as the lead's estimated value |
| Win / Lose | Close a deal as successful or unsuccessful; losing needs a reason |

Code uses exactly these words. If a new concept appears, add it here first.

## Bounded contexts

| Context | Module | Responsibility | Aggregate |
| --- | --- | --- | --- |
| Lead management | `Leads` | The lead lifecycle up to conversion | `Lead` |
| Customer registry | `Customers` | Who the customers are | `Customer` |
| Sales pipeline | `Sales` | Deals and their progress | `Deal` |

Context map: `Leads` is upstream of `Customers` and `Sales`. Both consume the integration event `LeadConvertedV1` published by `Leads` and translate it into their own model. No context reads another context's tables or classes; what one context may see of another is its `Contracts` (see the [architecture document](03-architecture.md#contracts)).

```
Leads ──LeadConvertedV1──► Customers   (registers a customer)
      └─LeadConvertedV1──► Sales       (opens a deal)
```

`Sales` stores only the `CustomerId` and the `LeadId` and never loads a `Customer` or a `Lead`. It needs no fact from another context beyond what `LeadConvertedV1` carries, so it uses no facade.

## Shared kernel

Kept minimal, in `Shared\Domain`:

- `AggregateRoot`: the base class of every aggregate. It records domain events and releases them. It declares no constructor, because the ORM hydrates an aggregate without calling one; the default of its property starts the recording
- `DomainEvent`: the interface of every domain event, with one read-only property, `occurredAt`
- `Identifier`: the base class of every identifier. Built from a string, in either case, and kept in lower case; accepts only a UUID v7, unless the class widens what it accepts, which only `SalesRepId` does; identifiers of two different classes are never equal. Each aggregate has an identifier class of its own, so one identifier cannot be passed where another is expected. It converts to its string, which the ORM needs to keep track of an aggregate
- `Email`: trimmed and normalised to lower case, validated; ASCII only, no quoted local part
- `Money`: integer amount in minor units plus a `Currency`; immutable; arithmetic and comparison only within one currency. The amount may be zero or negative: an aggregate that needs a positive value checks it
- `Currency`: enum of the active ISO 4217 currencies, without funds, precious metals and other special codes. The list is ISO 4217 List One, published on 2026-09-17 by SIX (`https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/lists/list-one.xml`)
- `SalesRepId`: identifier of a sales representative. Accepts any RFC 9562 UUID in canonical form, of any version, because no context owns the representatives and none generates their identifiers: the identity provider does, and the API takes the representative who calls from the subject of the access token ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md))
- `Clock`: interface for the current time, in UTC
- Failure types, in `Shared\Domain\Failure`: the base exceptions that every domain exception extends, each carrying a stable code (see [error handling](03-architecture.md#error-handling))

The reasoning behind the value objects is in [ADR 0019](adr/0019-value-objects-of-the-shared-kernel.md), and behind the wider rule of `SalesRepId` in [ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md).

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
| `InvalidIdentifier` | `invalid-identifier` | The string is not a UUID v7, or, for a `SalesRepId`, not a UUID |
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

State: `CustomerId`, `PersonName` (first and last name), `Email`, optional `CompanyName`, `CustomerStatus`, origin `LeadId`, `createdAt` and `updatedAt`.

`createdAt` is the time of the registration, which is when `Customers` handles the conversion: moments after the lead was converted, or later when the worker was away. `updatedAt` starts equal to it and moves when the customer is archived. Both come from the `Clock` and are the `occurredAt` of the event. They are stored to the second.

The value objects of the module:

| Value object | Rule | Exception and code |
| --- | --- | --- |
| `CustomerId`, `LeadId` | A UUID v7, see `Identifier`. `LeadId` names the lead the customer came from, an aggregate of `Leads`; `Customers` has a class of its own for it | `InvalidIdentifier`, `invalid-identifier` |
| `PersonName` | First and last name: surrounding whitespace is trimmed, 1 to 100 characters each, no control characters | `InvalidPersonName`, `invalid-person-name` |
| `CompanyName` | Trimmed, 1 to 200 characters, no control characters. A customer without a company has no `CompanyName`, never an empty one | `InvalidCompanyName`, `invalid-company-name` |

Trimming, length and encoding are handled exactly as in the Leads context. `PersonName` and `CompanyName` are classes of `Customers` with the same rules as those of `Leads`, not classes shared with it ([ADR 0028](adr/0028-each-context-owns-the-value-objects-of-its-language.md)). Their failures carry the same codes, because to a client they mean the same thing.

`CustomerStatus` is an enum of `Active` and `Archived`, stored and shown as `active` and `archived`. Only the aggregate sets it, so it has no failure of its own.

Status transitions:

| From | Operation | To |
| --- | --- | --- |
| (none) | `registerFromLead` | `Active` |
| `Active` | `archive` | `Archived` |

Invariants:

1. A customer is always registered with a name and an email: `registerFromLead` requires both, and no operation removes or replaces them.
2. Archiving an archived customer is rejected.

`Customers` has no rule about email addresses. Two customers may share one: a converted lead is closed, so a new lead with the same address can be captured and converted later, and it registers a second customer.

Any violated rule throws a domain exception that names it:

| Exception | Type | Code | Raised when |
| --- | --- | --- | --- |
| `CustomerNotFound` | `NotFound` | `customer-not-found` | No customer has the identifier |
| `CustomerAlreadyArchived` | `Conflict` | `customer-already-archived` | `archive` on an `Archived` customer |
| `CustomerAlreadyRegistered` | `Conflict` | `customer-already-registered` | A customer with the identifier was written by a registration that ran at the same time. Raised only by the primary key, see [registration from a lead](#registration-from-a-lead) |

No message contains personal data: messages reach the log and the client.

The domain events. Each also carries `customerId` and `occurredAt`:

| Event | Further payload |
| --- | --- |
| `CustomerRegistered` | `leadId`, `name`, `email`, optional `companyName` |
| `CustomerArchived` | |

No handler reacts to them yet, and `Customers` publishes no integration event.

### Registration from a lead

`Customers` registers a customer when it handles `LeadConvertedV1` from its queue `crm.customers`. The handler `RegisterCustomerOnLeadConverted` translates the event into the module's private command `RegisterCustomerFromLead` and dispatches it; the command runs in a transaction of its own and calls `Customer::registerFromLead`.

| `LeadConvertedV1` | `Customer` |
| --- | --- |
| `customerId` | `CustomerId`, the identifier of the new customer |
| `leadId` | `LeadId`, the origin |
| `firstName`, `lastName` | `PersonName` |
| `email` | `Email` |
| `companyName` | `CompanyName`, or none when it is `null` |
| `dealId`, `ownerId`, `estimatedValueAmount`, `estimatedValueCurrency`, `occurredAt` | Not used |

The value objects of `Customers` check what arrives, as they check any input. `Leads` accepted the same values under the same rules, so a refusal means the rules of the two contexts have drifted apart: the handler fails, is retried, and the message waits in the failure transport for a decision.

Registration is idempotent through the identifier the event carries ([ADR 0029](adr/0029-consumers-are-idempotent-through-the-carried-identifier.md)):

- The handler of `RegisterCustomerFromLead` does nothing when the repository already has a customer with the carried `CustomerId`: the event was handled before. The check runs inside the command's transaction. It protects against a repeated message and is not a business rule, so it lives in the handler and not in the aggregate.
- Two deliveries handled at the same time both pass the check. The primary key of `customers.customer`, `customer_pkey`, stops the second write, and the module names that violation `CustomerAlreadyRegistered` through its `UniqueIndexFailures` ([ADR 0020](adr/0020-unique-index-violations-become-domain-failures.md)). The consumer retries the message, finds the customer and does nothing.
- A repeated message never changes an existing customer: one that was archived in the meantime stays archived.

`LeadConvertedV1` is the only event `Customers` handles, so there is no order between events that registration depends on.

## Sales context

### Deal (aggregate root)

State: `DealId`, `CustomerId`, origin `LeadId`, `DealTitle`, value `Money`, `DealStage`, owner `SalesRepId`, optional `LossReason`, `createdAt`, `updatedAt` and optional `closedAt`. Like every aggregate it carries a version for optimistic locking.

`createdAt` is the time of the opening, which is when `Sales` handles the conversion: moments after the lead was converted, or later when the worker was away. `updatedAt` starts equal to it and moves with every operation that records an event; a no-op leaves it alone. `closedAt` is empty while the deal is open; `win` and `lose` set it to the time they close the deal, which is also the new `updatedAt`. All three come from the `Clock` and are the `occurredAt` of the event. They are stored to the second.

The customer, the origin lead and the owner are set when the deal is opened, and no operation changes them: the deal keeps the representative who owned the lead when it was converted.

The value objects of the module:

| Value object | Rule | Exception and code |
| --- | --- | --- |
| `DealId`, `CustomerId`, `LeadId` | A UUID v7, see `Identifier`. `CustomerId` names the customer the deal is with, an aggregate of `Customers`; `LeadId` names the lead the deal came from, an aggregate of `Leads`. `Sales` has classes of its own for them | `InvalidIdentifier`, `invalid-identifier` |
| `DealTitle` | Trimmed, 1 to 255 characters, no control characters | `InvalidDealTitle`, `invalid-deal-title` |
| `LossReason` | Trimmed, 1 to 500 characters, no control characters except tab and line breaks | `InvalidLossReason`, `invalid-loss-reason` |

Trimming, length and encoding are handled exactly as in the Leads context. `DealTitle` follows the character rules of `PersonName` and `CompanyName`, and `LossReason` those of `DisqualificationReason`; all are classes of `Sales` ([ADR 0028](adr/0028-each-context-owns-the-value-objects-of-its-language.md)).

A deal opened from a lead gets its initial title from `DealTitle::initial`: the customer's name followed by ` - initial deal`. The name is the company name when the lead had a company, and otherwise the first and last name joined by one space: `Example Ltd - initial deal`, `Ada Nowak - initial deal`. Each part the title uses is trimmed first, and a part that is then empty is refused with `InvalidDealTitle`, so a missing name never yields a title of the suffix alone. When there is a company, the person's name is not used and not checked. The longest initial title under the rules of `Leads`, a first and a last name of 100 characters each, has 216 characters. The limit of 255 is wider on purpose: the names arrive under the rules of another context, and a moderate widening there should not strand conversions in the failure transport. A title is personal data when it carries a person's name, so `InvalidDealTitle` does not repeat it.

`DealStage` is an enum of `Discovery`, `Proposal`, `Negotiation`, `Won` and `Lost`, stored and shown as `discovery`, `proposal`, `negotiation`, `won` and `lost`. The first three are open stages, the last two closed ones (`isClosed()`). Only the aggregate sets it, so it has no failure of its own.

Stage transitions:

| From | Operation | To |
| --- | --- | --- |
| (none) | `openFromLead` | `Discovery` |
| `Discovery` | `advance` | `Proposal` |
| `Proposal` | `advance` | `Negotiation` |
| `Negotiation` | `win` | `Won` |
| `Discovery`, `Proposal`, `Negotiation` | `lose` | `Lost` |

`changeValue` is allowed in any open stage and does not change the stage.

Invariants:

1. A deal's value is greater than zero, from the opening on.
2. `advance` moves exactly one stage forward, from `Discovery` or `Proposal`; stages cannot be skipped or reversed. `Negotiation` is left only by winning or losing.
3. Only a deal in `Negotiation` can be won.
4. Losing requires a reason (1 to 500 characters).
5. `Won` and `Lost` are closed: no operation is allowed afterwards, not even changing the value to the value the deal already has.
6. The value can be changed only while the deal is open, and only to a value in the deal's currency.
7. Changing the value to the value the deal already has is a no-op and records no event.

Any violated rule throws a domain exception that names it:

| Exception | Type | Code | Raised when |
| --- | --- | --- | --- |
| `DealNotFound` | `NotFound` | `deal-not-found` | No deal has the identifier |
| `DealAlreadyClosed` | `Conflict` | `deal-already-closed` | Any operation on a `Won` or `Lost` deal |
| `DealAlreadyInNegotiation` | `Conflict` | `deal-already-in-negotiation` | `advance` on a deal in `Negotiation`, which is won or lost instead |
| `DealNotInNegotiation` | `Conflict` | `deal-not-in-negotiation` | `win` on a deal in `Discovery` or `Proposal` |
| `DealValueNotPositive` | `InvalidValue` | `deal-value-not-positive` | `openFromLead` or `changeValue` with an amount of zero or less |
| `DealCurrencyMismatch` | `InvalidValue` | `deal-currency-mismatch` | `changeValue` with a value in a currency other than the deal's |
| `DealAlreadyOpened` | `Conflict` | `deal-already-opened` | A deal with the identifier was written by an opening that ran at the same time. Raised only by the primary key, see [opening from a lead](#opening-from-a-lead) |

When several rules are broken at once, the first in this order is reported: the deal is closed, its stage is wrong, the value is not positive, the value is in another currency. A value that is wrong for any deal comes before one that is wrong only for this deal. The value objects are built before the deal's method runs, so a malformed value (`unknown-currency`, `invalid-loss-reason`) is reported before any rule of the deal; a deal that does not exist is reported before everything else.

The currency rule is the deal's own failure and not the shared kernel's `CurrencyMismatch`: that one belongs to arithmetic on `Money`, and `changeValue` does no arithmetic. It replaces the value; the rule it breaks is invariant 6, and its message names both currencies. No message contains personal data: messages reach the log and the client.

The domain events. Each also carries `dealId` and `occurredAt`:

| Event | Further payload |
| --- | --- |
| `DealOpened` | `customerId`, `leadId`, `title`, `value`, `ownerId` |
| `DealAdvanced` | `stage`, the stage the deal reached |
| `DealValueChanged` | `value`, the new value |
| `DealWon` | |
| `DealLost` | `reason` |

Every one of them implements `DealEvent`, an interface of the module that extends `DomainEvent` and exposes `dealId`, so whatever happens to a deal can be handled as one kind of event. A new event of the deal implements it as well; a unit test fails otherwise.

`Sales` publishes no integration event. One handler reacts to every `DealEvent`: it sends the module's private message `DealProjectionDue` through the outbox, which brings the deal's entry in the deals list up to date after the commit ([ADR 0030](adr/0030-deals-list-from-an-elasticsearch-projection.md), [ADR 0031](adr/0031-module-private-messages-through-the-outbox.md)). The projection is a read model, not part of the domain: it holds no rule and changes no deal. A no-op records no event and therefore sends no message.

### Opening from a lead

`Sales` opens a deal when it handles `LeadConvertedV1` from its queue `crm.sales`. The handler `OpenDealOnLeadConverted` translates the event into the module's private command `OpenDealFromLead` and dispatches it; the command runs in a transaction of its own and calls `Deal::openFromLead`.

| `LeadConvertedV1` | `Deal` |
| --- | --- |
| `dealId` | `DealId`, the identifier of the new deal |
| `customerId` | `CustomerId`, the customer the deal is with |
| `leadId` | `LeadId`, the origin |
| `companyName`, `firstName`, `lastName` | `DealTitle`, through `DealTitle::initial` |
| `estimatedValueAmount`, `estimatedValueCurrency` | The value, a `Money` |
| `ownerId` | The owner, a `SalesRepId` |
| `email`, `occurredAt` | Not used |

The value objects and the deal check what arrives, as they check any input. `Leads` accepted the same values under its own rules and converts only a lead with an owner and a positive estimated value, so a refusal (`invalid-deal-title`, `unknown-currency`, `deal-value-not-positive`, `invalid-identifier`) means the rules of the two contexts have drifted apart: the handler fails, is retried, and the message waits in the failure transport for a decision.

Opening is idempotent through the identifier the event carries ([ADR 0029](adr/0029-consumers-are-idempotent-through-the-carried-identifier.md)):

- The handler of `OpenDealFromLead` does nothing when the repository already has a deal with the carried `DealId`: the event was handled before. The check runs inside the command's transaction. It protects against a repeated message and is not a business rule, so it lives in the handler and not in the aggregate.
- Two deliveries handled at the same time both pass the check. The primary key of `sales.deal`, `deal_pkey`, stops the second write, and the module names that violation `DealAlreadyOpened` through its `UniqueIndexFailures` ([ADR 0020](adr/0020-unique-index-violations-become-domain-failures.md)). The consumer retries the message, finds the deal and does nothing.
- A repeated message never changes an existing deal: one that was advanced, revalued, won or lost in the meantime stays as it is.

`LeadConvertedV1` is the only event `Sales` handles, so there is no order between events that opening depends on. `Sales` and `Customers` handle the conversion independently: for a moment a deal may name a customer that `Customers` has not registered yet, or the other way round. `Sales` never checks that the customer exists, and archiving a customer leaves its deals as they are.

## Integration events

Integration events are the published language between contexts. They are separate classes from domain events, live in the publishing module's `Contracts\Event` namespace, contain only scalars, and are versioned by class name.

Outside PHP an event is known by its name, `<module>.<event>.v<version>` in lower-case snake case. The name follows from the class name when the event is introduced and never changes afterwards; it is the routing key on the broker and the `type` of the message (see [communication between modules](03-architecture.md#communication-between-modules)).

| Event | Name | Published by | Payload | Consumers |
| --- | --- | --- | --- | --- |
| `LeadConvertedV1` | `leads.lead_converted.v1` | Leads | `leadId`, `customerId`, `dealId`, `firstName`, `lastName`, `email`, `companyName`, `ownerId`, `estimatedValueAmount`, `estimatedValueCurrency`, `occurredAt` | Customers: register customer. Sales: open deal |

The payload of `LeadConvertedV1`, built from the domain event `LeadConverted`:

| Property | Type | From `LeadConverted` |
| --- | --- | --- |
| `leadId`, `customerId`, `dealId` | `string` | The identifiers |
| `firstName`, `lastName` | `string` | `name` |
| `email` | `string` | `email` |
| `companyName` | `?string` | `companyName`; `null` when the lead has no company |
| `ownerId` | `string` | `ownerId` |
| `estimatedValueAmount` | `int` | `estimatedValue`, the amount in minor units |
| `estimatedValueCurrency` | `string` | `estimatedValue`, the ISO 4217 code |
| `occurredAt` | `string` | `occurredAt`, in the API's timestamp format: ISO 8601 in UTC, to the second, with the suffix `Z` (`2026-11-14T12:30:00Z`) |

`Leads` publishes it from `PublishLeadConverted`, a handler of its domain event `LeadConverted`, inside the transaction of the conversion, and registers its name in `LeadsIntegrationEvents` in its `Infrastructure/Messaging/`.

The table above is the published language. A module-private message, such as `sales.deal_projection_due.v1` of `Sales`, travels the same way but is not part of it: no other context may consume it ([ADR 0031](adr/0031-module-private-messages-through-the-outbox.md)).

Consumers are idempotent: handling the same event twice finds the aggregate already created under the carried identifier and does nothing ([ADR 0029](adr/0029-consumers-are-idempotent-through-the-carried-identifier.md)). Delivery is at-least-once and unordered, so a consumer also never assumes that an earlier event was handled first. How each consumer translates the event is described in its context: [registration from a lead](#registration-from-a-lead) and [opening from a lead](#opening-from-a-lead).

## Modelling rules

- Aggregates reference other aggregates by identifier only.
- One transaction changes one aggregate. Anything that spans aggregates is eventually consistent and driven by events.
- Value objects are immutable, self-validating, and compared by value.
- Enums model closed sets (`LeadStatus`, `LeadSource`, `DealStage`, `CustomerStatus`); transition rules belong to the aggregate or the enum, never to handlers.
- Time comes from `Clock`; the domain never calls `new DateTimeImmutable()` for "now".
