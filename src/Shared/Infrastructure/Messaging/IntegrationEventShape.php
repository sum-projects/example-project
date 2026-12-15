<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

final readonly class IntegrationEventShape
{
    private const array SCALARS = ['string', 'int', 'float', 'bool'];

    /**
     * @param class-string $class
     *
     * @return list<ReflectionParameter>
     *
     * @throws LogicException
     */
    public function parametersOf(string $class): array
    {
        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new LogicException(\sprintf('The integration event %s cannot be instantiated.', $class));
        }

        $parameters = $reflection->getConstructor()?->getParameters() ?? [];
        $promoted = [];
        foreach ($parameters as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isVariadic() || !$parameter->isPromoted() || !$reflection->getProperty($parameter->getName())->isPublic()) {
                throw new LogicException(\sprintf('Parameter "%s" of the integration event %s must be a promoted public property.', $parameter->getName(), $class));
            }

            if (!$type instanceof ReflectionNamedType || !$type->isBuiltin() || !\in_array($type->getName(), self::SCALARS, true)) {
                throw new LogicException(\sprintf('Property "%s" of the integration event %s must be a string, int, float or bool, nullable or not.', $parameter->getName(), $class));
            }

            $promoted[$parameter->getName()] = true;
        }

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !isset($promoted[$property->getName()])) {
                throw new LogicException(\sprintf('Public property "%s" of the integration event %s is not a promoted constructor parameter, so it would be written and never read.', $property->getName(), $class));
            }
        }

        return $parameters;
    }
}
