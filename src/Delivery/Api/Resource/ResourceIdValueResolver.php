<?php declare(strict_types=1);

namespace App\Delivery\Api\Resource;

use Override;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final readonly class ResourceIdValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<ResourceId>
     */
    #[Override]
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (ResourceId::class !== $argument->getType()) {
            return [];
        }

        $routeParameter = $request->attributes->get($argument->getName());
        $id = \is_string($routeParameter) ? ResourceId::tryFromString($routeParameter) : null;

        return [$id ?? throw new BadRequestHttpException('The identifier in the path is not a UUID v7.')];
    }
}
