# 0037. Classic OpenAPI attributes until Nelmio reads the spec attributes

Status: Accepted (2026-12-15)

## Context

swagger-php 7 marks its whole classic layer deprecated, removed in 8.0: every class of `OpenApi\Attributes` (`OA\Get`, `OA\Response`, `OA\MediaType`, `OA\JsonContent`, `OA\Property`, `OA\PathParameter`, `OA\Schema`) names a replacement in `OpenApi\Spec`. The IDE strikes through every OpenAPI attribute of the `Api` channel, and the channel's own attributes in `src/Delivery/Api/OpenApi/` extend deprecated classes.

[ADR 0025](0025-openapi-from-attributes-enforced-by-tests-and-fuzzing.md) generates the description with NelmioApiDocBundle. Its newest release, 5.14.0, accepts swagger-php `^5.7.8 || ^6.0 || ^7.0` and builds the description from the classic pipeline only: it collects attributes through swagger-php's `AttributeAnnotationFactory`, which keeps an attribute only when it is an `OpenApi\Annotations\AbstractAnnotation`. A `OpenApi\Spec` attribute is not one, so Nelmio drops it without an error. Its own `#[Model]` extends the classic `OA\Attachable`. The roadmap of swagger-php names this case: integrations that build annotation objects themselves are not reached by its bridge from classic to spec.

Moving the attributes to `OpenApi\Spec` now would therefore empty `/api/doc.json`, and every functional test of the channel, which validates against it, would fail.

## Decision

The `Api` channel keeps the classic attributes of `OpenApi\Attributes` while NelmioApiDocBundle builds the description from them. They work unchanged through swagger-php 7.x, as its deprecation markers promise.

The move to `OpenApi\Spec` is made in one change when NelmioApiDocBundle reads spec attributes, or before swagger-php 8 is required by any dependency, whichever comes first. It rewrites `ProblemResponse`, `ResourceIdInPath`, `UnauthorizedResponse` and the attributes of every endpoint and DTO; swagger-php ships a Rector set for `OpenApi\Attributes` to `OpenApi\Spec`.

## Consequences

- The IDE keeps showing the OpenAPI attributes as deprecated. The marking is known and recorded here, not an oversight.
- Nelmio's constraint caps swagger-php below 8, so a `composer update` cannot remove the classic attributes under the channel.
- The migration is deferred work with a known trigger and a known tool.

## Alternatives considered

- **Replace Nelmio with swagger-php's `Builder` in spec mode.** Spec attributes now, no deprecated classes. Rejected for now: the channel would lose what Nelmio derives from Symfony (routes, `#[MapRequestPayload]` bodies, `#[MapQueryString]` parameters, `#[Model]` schemas of DTOs) and would have to describe it by hand or with its own describers.
- **Write the spec attributes next to the classic ones.** Both kinds on every endpoint until Nelmio catches up. Rejected: two descriptions of the same endpoint that nothing keeps in step.
