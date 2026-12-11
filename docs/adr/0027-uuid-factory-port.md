# 0027. A UuidFactory port for identifiers

Status: Accepted (2026-12-11)

## Context

[ADR 0005](0005-application-generated-uuid-v7.md) generates identifiers at the entry point "through an injected generator" and does not name it. The generator was Symfony's `UuidFactory`, injected into each caller, which then wrote `->create()->toRfc4122()`: the controllers that capture and convert a lead, and the event bus, which gives every integration event a message id. Each caller knew how a UUID is made and turned into the string that a command carries.

## Decision

`App\Shared\Application\UuidFactory` is a port with one method:

```php
public function create(): string;
```

It answers the RFC 4122 string of a new UUID v7.

`App\Shared\Infrastructure\Uid\SymfonyUuidFactory` implements it over Symfony's `UuidFactory`, with `timeBased()`. `src/Shared/config/packages/uid.yaml` pins `default_uuid_version` and `time_based_uuid_version` to 7, so the version does not move with the framework's default. `src/Shared/config/services.yaml` aliases the port to the implementation.

The controllers that create identifiers (capture, convert) and `MessengerEventBus`, for the message id, use the port.

ADR 0005 stands: this record names its injected generator.

## Consequences

- A caller asks for an identifier and gets the string a command carries. It names no Symfony type.
- The port lives in `Shared\Application`, which the delivery layer, a module's `Application` and `Infrastructure` may all use. A module's handler that ever needs a new identifier reaches it without a vendor class, which `Application` may not name.
- A test can replace the port with a fixed sequence of identifiers.
- The version is fixed in one file and checked by an integration test of the implementation.

## Alternatives considered

- **Symfony's `UuidFactory` injected into each caller**, with `->create()->toRfc4122()`. The previous state. Rejected by the user as noise.
- **`Uuid::v7()` called statically.** Rejected: static service access, against the coding rules, and not replaceable in a test.
