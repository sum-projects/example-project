# 0023. Code explains itself, without comments

Status: Accepted (2026-12-11)

## Context

The coding rules said "Comments explain why, not what". Nothing checked it, and a comment that explains why drifts from the code it sits on as easily as one that explains what: no test, no type and no tool reads it. The code already has better carriers for meaning: the names of classes, methods and constants, explaining variables, named arguments, the names of tests and the messages of assertions. A reason that no name can carry, the motivation of a business rule, a quirk of a vendor, an ordering, already has a home that is reviewed and kept current: `docs/` and the ADRs.

Doc comments are a separate case. PHPStan reads their types (`@param list<Violation>`, `@template`), which PHP's own types cannot express, so they carry checked information. Their prose does not.

## Decision

PHP code in `src/`, `tests/` and `tools/` has no comments: no `//`, no `#`, no `/* */`.

A doc comment declares types only. It may hold the tags `@param`, `@return`, `@var`, `@throws`, `@template`, `@template-covariant`, `@template-contravariant`, `@extends`, `@implements`, `@use` and every `@phpstan-*` tag except `@phpstan-ignore*`. It has no summary and no description, and no tag carries prose after its type or its variable.

Meaning goes into names: a class, a method, a constant, an explaining variable, a named argument, a test name or an assertion message. A "why" that no name can carry goes into `docs/` or an ADR, in the same change.

The rule is enforced by the project's sniff `App\Tools\CodingStandard\NoCommentSniff` (`tools/CodingStandard/NoCommentSniff.php`), which ECS runs ([ADR 0024](0024-ecs-runs-the-coding-standard.md)). It reads doc comments with Slevomat's annotation parser and reports a comment, a description, a tag that declares no type, and prose after a tag's type.

The sniff skips configuration written in PHP: `bin/`, `config/`, `public/`, `deptrac.php`, `ecs.php` and `rector.php`. Configuration has no names through which to explain itself, and it keeps short comments on why, like YAML, the Makefile, the Dockerfiles and the rest of the configuration.

Generated Doctrine migrations arrive with generated comments. `make migration` runs ECS with `--fix` on the module's migrations, and kubawerlos' `NoDoctrineMigrationsGeneratedCommentFixer` removes them.

This replaces the coding rule "Comments explain why, not what".

## Consequences

- A comment cannot go stale, because there is none. What it would have said is a name, which the code uses, or a paragraph in `docs/`, which review keeps current.
- `@phpstan-ignore` cannot be written with a reason after it, nor at all: a suppression is not a type. This matches the quality gate, which uses no suppressions.
- Tags that tools other than PHPStan read, such as `@see`, `@deprecated`, `@internal` or `@psalm-*`, are not available. A deprecation would have to be expressed by the `#[\Deprecated]` attribute.
- A reason that a developer cannot place in a name costs a change in `docs/`. A subagent that cannot place it reports it instead of writing a comment.
- Configuration and code follow different rules, and the boundary is a list of paths in `ecs.php`. A new configuration file in PHP outside these paths is checked like code.

## Alternatives considered

- **Comments explain why.** The previous rule. Rejected: nothing enforced it, and a comment that explains why goes stale as easily as any other.
- **The rule enforced by review only.** Rejected by the user: a structural rule belongs to a tool.
- **No comments in configuration either.** Rejected by the user: configuration has no names that could carry the reason, and a short comment on why a setting has its value is the only place for it next to the setting.
