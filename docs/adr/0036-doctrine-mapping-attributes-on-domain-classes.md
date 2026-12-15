# 0036. Doctrine mapping attributes on domain classes

Status: Accepted (2026-12-15). Supersedes [0004](0004-doctrine-xml-mapping.md).

## Context

[ADR 0004](0004-doctrine-xml-mapping.md) mapped aggregates and embeddables with XML files in each module's `Infrastructure/Persistence/Mapping`, so that D1 held without exceptions: a Domain class imported nothing from a vendor. Its cost showed in practice: a property and its column lived in two files, the XML repeated every property name as a string that no tool followed through a rename, and the mapping of a class could not be read next to the class.

PHP attributes are metadata. An attribute is not instantiated until something reflects on it, so a domain class that carries `#[ORM\Column]` loads, runs and is unit tested without Doctrine doing anything; the import names a class and calls nothing. The user preferred the mapping on the class.

## Decision

Map aggregates and embeddable value objects with the attributes of `Doctrine\ORM\Mapping` on the Domain classes themselves. Each module registers its `Domain` directory with the `attribute` driver in its `config/packages/doctrine.yaml`. The XML files and `validate_xml_mapping` are removed.

D1 gets one named exception: a module's Domain may name the mapping attributes of the ORM, and nothing else of it or of any vendor. Deptrac enforces the exception narrowly: the layer `OrmMapping` holds only the attributes a column mapping needs (`Entity`, `Table`, `Index`, `UniqueConstraint`, `Id`, `Column`, `Embeddable`, `Embedded`, `Version`), is carved out of the layer `Doctrine`, and is the only vendor layer a module's Domain may depend on. An association attribute stays outside it, as B2 bars associations between modules and no module needs one inside.

Column types are named by their string (`'datetimetz_immutable'`, `'leads_lead_id'`), not by a constant of DBAL, so that the Domain does not import DBAL. Custom DBAL types stay in `Infrastructure/Persistence/Type`.

The partial unique index `lead_active_email_uniq` writes its `WHERE` clause as PostgreSQL reports it, `(((status)::text <> 'converted'::text) AND ((status)::text <> 'disqualified'::text))`: with any other spelling the schema comparator finds a difference on every migration diff.

## Consequences

- A property and its column are declared in one place; a rename in the IDE follows both.
- The Domain depends on a vendor namespace at the source level. Deleting Doctrine would leave attributes naming classes that do not exist; PHP tolerates that until something reflects on them, so the domain's unit tests would still run.
- The column names stay those of the underscore naming strategy, as before; the generated schema is the same as the one from XML, which `doctrine:schema:validate` confirmed against the migrated database when the mapping moved.
- `ModulePersistenceTest` checks that a module whose Domain declares an entity has the entity mapped, in place of checking for XML files.
- A new attribute of the ORM in Domain (an association, a lifecycle callback, a generated value) fails Deptrac until this record is extended.

## Alternatives considered

- **Keep XML ([ADR 0004](0004-doctrine-xml-mapping.md)).** D1 without an exception. Rejected by the user in favour of the mapping on the class.
- **Allow all of `Doctrine\ORM\Mapping` in Domain.** Simpler to configure, but the namespace also holds `ClassMetadata`, the drivers and the naming strategies, which a domain class must never use.
- **Separate persistence entities mapped by hand to domain objects.** Rejected for the same reason as in 0004: it doubles the model.
