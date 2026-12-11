---
paths:
  - "src/**/*.php"
  - "tests/**/*.php"
  - "tools/**/*.php"
---

# Code that explains itself

Digest for these paths. The binding text is `docs/06-quality-standards.md` ("Coding rules") and ADR 0023.

- No comments: no `//`, `#` or `/* */`. What a comment would say goes into a name: a class, a method, a constant, an explaining variable, a named argument, a test name or an assertion message.
- A doc comment declares types only: `@param`, `@return`, `@var`, `@throws`, `@template*`, `@extends`, `@implements`, `@use`, `@phpstan-*`. No summary, no description and no prose after a tag's type or variable. `@phpstan-ignore` is never used.
- A reason that no name can carry (a business rule's motivation, a vendor quirk, an ordering) goes into `docs/` or an ADR in the same change. A subagent that cannot place it reports it.
- `make cs` (ECS with `App\Tools\CodingStandard\NoCommentSniff`) fails on any comment. Configuration (YAML, Makefile, Dockerfile, `config/*.php`, `ecs.php`, `rector.php`, `deptrac.php`) keeps short comments on why.
- Every class is `final` unless it is abstract; ECS checks it.
