<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

/**
 * What an integration event class has to look like for the wire format to carry it both ways:
 * its public properties are exactly the promoted parameters of its constructor, each a string, an
 * int, a float or a bool, nullable or not. The serializer writes the first and reads the second,
 * so an event that breaks this encodes fine and can never be decoded.
 */
final readonly class IntegrationEventShape
{
    private const array SCALARS = ['string', 'int', 'float', 'bool'];

    /**
     * @param class-string $class
     *
     * @return list<\ReflectionParameter> the constructor parameters, in order
     *
     * @throws \LogicException when the class does not have the shape
     */
    public function parametersOf(string $class): array
    {
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new \LogicException(\sprintf('The integration event %s cannot be instantiated.', $class));
        }

        $parameters = $reflection->getConstructor()?->getParameters() ?? [];
        $promoted = [];
        foreach ($parameters as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isVariadic() || !$parameter->isPromoted() || !$reflection->getProperty($parameter->getName())->isPublic()) {
                throw new \LogicException(\sprintf('Parameter "%s" of the integration event %s must be a promoted public property.', $parameter->getName(), $class));
            }

            if (!$type instanceof \ReflectionNamedType || !$type->isBuiltin() || !\in_array($type->getName(), self::SCALARS, true)) {
                throw new \LogicException(\sprintf('Property "%s" of the integration event %s must be a string, int, float or bool, nullable or not.', $parameter->getName(), $class));
            }

            $promoted[$parameter->getName()] = true;
        }

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !isset($promoted[$property->getName()])) {
                throw new \LogicException(\sprintf('Public property "%s" of the integration event %s is not a promoted constructor parameter, so it would be written and never read.', $property->getName(), $class));
            }
        }

        return $parameters;
    }
}
