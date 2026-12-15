# 0035. PHPStan rules for the contracts and for readonly classes

Status: Accepted (2026-12-15)

## Context

Two rules were left to review although a tool could check them, and the quality standards listed them as gaps waiting for a decision. C2, an Invariant: no domain types in `Contracts`, only `readonly` DTOs made of scalars and identifiers. The `readonly` part of D2, a Default: value objects, commands, queries, events and DTOs are `readonly`; its `final` part has been checked by ECS since [ADR 0024](0024-ecs-runs-the-coding-standard.md).

The code already kept both rules: every class in `Contracts` is a `final readonly` class of scalars and lists of the module's own DTOs, and outside aggregates, exceptions and the infrastructure every class is `readonly`. Nothing stopped the next change from breaking them.

## Decision

Two rules of the project's own, in `tools/PHPStan/`, registered in `phpstan.dist.neon`, run by `make stan` on `src/`, `tests/` and `tools/`.

**`ContractsCarryOnlyScalarsRule` (C2)** checks every class-like in `App\<Module>\Contracts\`:

- a class is `final` and `readonly`;
- each of its properties, its own or taken from a trait, is a scalar, a nullable scalar, or an array whose keys and values are such types or classes of the same module's `Contracts`; an array without a declared value type is refused;
- an interface, the facade, takes and returns only those types, or returns `void`;
- a class or interface extends and implements only types of the same module's `Contracts`;
- an enum is refused.

A trait is not checked on its own: PHPStan reports no class node for a trait declaration, and a trait's properties are checked in each DTO that uses it.

**`InnerLayerClassesAreReadonlyRule` (D2)** requires `readonly` on every class in `App\<Top>\Domain\`, `App\<Top>\Application\` and `App\<Top>\Contracts\`, of the modules and of `Shared`, and in `App\Delivery\<Channel>\<Resource>\Request\` and `\Response\`. Exempt are `App\Shared\Domain\AggregateRoot` and its subclasses, whose state changes by design, and every `Throwable`, because a readonly class cannot extend the non-readonly `\Exception`. Interfaces and enums are not classes and are not checked.

The rules recognise the kinds of D2 by where a class lives, not by what it is: the inner layers hold value objects, commands, queries, events, DTOs and the handlers, which are readonly services. Infrastructure and the entry points are outside the rule, because they hold stateful services and subclasses of vendor classes.

A class in `Contracts` that is not `readonly` is reported by both rules, each under its own identifier (`crm.contractsNotFinalReadonly`, `crm.classNotReadonly`).

The rules are tested with PHPStan's `RuleTestCase`. A test writes its sources to a temporary directory and maps the classes they declare to their files with an autoloader of its own, so that PHPStan reflects a trait as it would in the project; no source with a deliberate violation is kept in the repository.

## Consequences

- C2 and the `readonly` part of D2 fail `make qa` instead of waiting for review. D2's other parts, enums for closed sets, named constructors and no setters, stay with review.
- No new dependency: the rules use PHPStan's own API, which is already installed.
- The rules follow the layout of `src/`. A new layer directory or a new kind of class outside these namespaces is not checked until the rule names it.
- A backed enum in a contract, as a closed set, needs a change of C2 first; the rule refuses it.
- An upgrade of PHPStan can change the reflection API the rules use; their tests fail if it does.

## Alternatives considered

- **PHPat** (phpat/phpat). Rejected: a new dependency, and its assertions are about dependencies and class modifiers, not about the types of properties and of method signatures that C2 needs.
- **A PHP_CodeSniffer sniff in ECS for `readonly`.** Rejected: a sniff sees tokens, not types, so it cannot tell an aggregate or an exception from a value object without reflection.
- **Requiring `readonly` everywhere in `src/`.** Rejected by the user: broader than D2, and it needs an exception list for the stateful services of the infrastructure (`CommandTransaction`, `TransactionMiddleware`).
- **Requiring `readonly` only in `Domain` and `Contracts`.** Rejected by the user: it leaves the commands and messages in `Application` and the channel's DTOs to review.
- **C2 for DTOs only, refusing every interface.** Rejected by the user: the facade the architecture places in `Contracts` would fail the rule on arrival.
