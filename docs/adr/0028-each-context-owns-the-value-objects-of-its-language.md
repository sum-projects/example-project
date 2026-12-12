# 0028. Each context owns the value objects of its language

Status: Accepted (2026-12-12)

## Context

`Customers` needs a person's name and a company name. `Leads` already has `PersonName` and `CompanyName`, and the customer's values arrive from a lead, so today the rules are the same. `Customers` also needs a class for the identifier of the lead a customer came from, as `Leads` already has classes of its own for `CustomerId` and `DealId`.

A module may not use another module's `Domain` (B1), so `Customers` can either have classes of its own or the classes move to the shared kernel. The shared kernel is kept minimal (L3). What it holds today, after [ADR 0019](0019-value-objects-of-the-shared-kernel.md), are values whose rules no context sets for itself: the base of every identifier, an email address, money with its ISO 4217 currency, the identifier of a sales representative.

## Decision

The user chose classes of its own for each context.

- `Customers\Domain` has `PersonName` and `CompanyName` with the rules of `Leads`, and its own failures `InvalidPersonName` and `InvalidCompanyName` with the same codes, `invalid-person-name` and `invalid-company-name`.
- It has its own `LeadId`, next to its `CustomerId`, both extending `Identifier`.
- Their persistence is the module's own as well: an embeddable mapping of `PersonName`, and the DBAL types `customers_customer_id`, `customers_lead_id` and `customers_company_name`.

Nothing moves to `Shared\Domain`.

## Consequences

- Two classes with the same name and rules exist in two modules, each with its own tests. The duplication is deliberate and is not removed by a refactoring.
- Each context may change its rules without the other. A drift shows up at run time and not at compile time: the event carries strings, and a value that `Customers` refuses fails its consumer and waits in the failure transport.
- A failure with one code means the same to a client whichever module raised it.
- The shared kernel does not grow with business vocabulary.

## Alternatives considered

- **`PersonName` and `CompanyName` in `Shared\Domain`.** Rejected by the user: a name is the language of a context, not a rule that no context sets for itself, and every module would be bound to one definition of it.
- **`Customers` keeps the names as strings.** Rejected: the aggregate would accept whatever was delivered and could no longer guard the first invariant of `Customer`, a registration with a name and an email.
- **`Customers` uses the classes of `Leads`.** Not possible: B1 is an invariant.
