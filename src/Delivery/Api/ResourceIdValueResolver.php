<?php declare(strict_types=1);

namespace App\Delivery\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Where the channel checks the identifier in a path, once for every endpoint: the route takes any
 * segment, and a malformed identifier addresses nothing, so it is a 400 and not a 404 (ADR 0022).
 * A controller asks for it as `ResourceId $id`, named after the route parameter.
 */
final readonly class ResourceIdValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<ResourceId>
     */
    #[\Override]
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (ResourceId::class !== $argument->getType()) {
            return [];
        }

        $value = $request->attributes->get($argument->getName());
        $id = \is_string($value) ? ResourceId::tryFromString($value) : null;

        return [$id ?? throw new BadRequestHttpException('The identifier in the path is not a UUID v7.')];
    }
}
