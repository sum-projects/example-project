# 0024. ECS runs the coding standard

Status: Accepted (2026-12-11)

## Context

The coding standard ran on PHP-CS-Fixer with `.php-cs-fixer.dist.php`. PHP-CS-Fixer rewrites code; it has no way to report a rule that it cannot fix. Two rules needed exactly that: no comments ([ADR 0023](0023-code-explains-itself-without-comments.md)), and the `final` part of D2, which the quality standards listed as a gap waiting for a decision on the rule set. Both are natural PHP_CodeSniffer sniffs.

## Decision

symplify/easy-coding-standard 13.3 runs the coding standard, from `ecs.php`. It replaces the PHP-CS-Fixer runner and `.php-cs-fixer.dist.php`.

**The PHP-CS-Fixer rules stay the same.** ECS 13 no longer loads PHP-CS-Fixer sets by name, so `ecs.php` expands `@PER-CS`, `@Symfony`, `@autoPHPMigration`, `@autoPHPMigration:risky`, `@autoPHPUnitMigration:risky` and the project's own rules into their fixers through PHP-CS-Fixer's `RuleSet` and `FixerFactory`, and registers each fixer with its configuration. PHP-CS-Fixer and kubawerlos/php-cs-fixer-custom-fixers stay installed, as libraries.

**PHP_CodeSniffer sniffs join them:**

- Slevomat's `SlevomatCodingStandard.Classes.RequireAbstractOrFinal` (slevomat/coding-standard): every class is `final` unless it is abstract. This enforces the `final` part of D2.
- The project's `App\Tools\CodingStandard\NoCommentSniff` (ADR 0023).

**The PHP engine always runs.** ECS 13.3 hands a run to an experimental Go engine, "blink", a downloaded binary, whenever that engine supports every configured rule, and falls back to the PHP engine silently otherwise. `make cs`, `make cs-fix` and `make migration` run `ecs check --no-blink`, so that a run is the same everywhere and the project's sniff always runs.

**The Composer plugin of PHP_CodeSniffer is disabled.** `dealerdirect/phpcodesniffer-composer-installer` is set to `false` under `allow-plugins` in `composer.json`: ECS loads sniffs by class, not from registered standards.

## Consequences

- One configuration of one standard. A fixer and a sniff are registered in the same list.
- A rule that ECS cannot fix fails `make cs`; `make cs-fix` leaves it to the developer.
- Upgrading PHP-CS-Fixer changes the expanded sets exactly as it would have changed the named sets: the expansion is done by PHP-CS-Fixer's own classes at every run.
- The `readonly` part of D2 is still unchecked.
- The project has code outside `src/` and `tests/`: `tools/`, under the namespace `App\Tools\`, autoloaded for development only. PHPStan and Rector analyse it; Deptrac does not, because it is no part of the application.

## Alternatives considered

- **PHP-CS-Fixer alone.** Rejected: no sniffs, so neither the comment rule nor the `final` rule could be checked.
- **ECS next to PHP-CS-Fixer.** Rejected: two configurations of one standard, run by two commands.
- **ECS without Slevomat**, with sniffs of the project's own only. Rejected by the user. Slevomat brings a maintained sniff for `final` and the annotation parser that the comment sniff uses.
