# Product overview

## Purpose

A back-office CRM API for a small sales team. It tracks a potential customer from the moment they show interest until the sale is won or lost.

## The process

```
            capture        contact         qualify          convert
 (nothing) ────────► New ─────────► Contacted ─────► Qualified ─────► Converted
                      │                 │                │                │
                      └──── disqualify ─┴────────────────┘                │
                                        ▼                                 │ LeadConverted
                                  Disqualified                            ▼
                                                        ┌─────────────────┴────────────────┐
                                                        ▼                                  ▼
                                               Customer registered                    Deal opened
                                                                                           │
                                             Discovery ─► Proposal ─► Negotiation ─► Won   │
                                                  └───────────┴────────────┴───────► Lost ◄┘
```

1. **Capture.** A lead (a person, optionally from a company, with an email address and a source) is entered into the system.
2. **Assign and contact.** A sales representative is assigned as the owner and records that the lead was contacted.
3. **Qualify or disqualify.** After contact, the owner either qualifies the lead by estimating its value or disqualifies it with a reason.
4. **Convert.** A qualified lead is converted. This closes the lead and, as a consequence, registers a customer and opens a deal for that customer with the estimated value.
5. **Work the deal.** The deal advances through its stages until it is won or lost.

## Users

One role: the sales representative. Every authenticated user may perform every operation. Users authenticate with an identity provider and call the API with its access token; the token's subject identifies the representative ([ADR 0034](adr/0034-stateless-authentication-with-an-oidc-resource-server.md)). A representative the process needs, such as the owner a lead is assigned to, is still named explicitly in the request: who calls is not who owns.

## Scope

In scope:

- Lead lifecycle: capture, assign, contact, qualify, disqualify, convert
- Customers: created from converted leads, listed, viewed, archived
- Deals: created from converted leads, advanced, won, lost
- Listing and filtering for all three

Out of scope, on purpose:

- A user interface
- Roles, permissions and teams
- Activities, notes, tasks, email integration
- Products, quotes, invoicing
- Reporting and forecasting
- Multi-tenancy

The scope is kept small so that every part of it can be built to a production standard.

## Quality goals

| Goal | How it is met |
| --- | --- |
| Business rules cannot be bypassed | Invariants live in aggregates and are unit tested without a framework |
| Modules stay independent | Communication only through a module's `Contracts`, with integration events for every side effect; boundaries checked by Deptrac |
| No lost or phantom events | Transactional outbox, a relay to the message broker, idempotent consumers |
| Predictable API | One delivery channel that owns the conventions, RFC 9457 errors, generated OpenAPI description |
| Only known users act | Every request to the API carries an access token of the identity provider, verified offline against its published keys |
| Reproducible environment | Everything runs in Docker through one Makefile |
| The running system can be understood | Structured logs, one trace from the HTTP request to the last consumer, metrics of every backing service, shown in Grafana on demand |
