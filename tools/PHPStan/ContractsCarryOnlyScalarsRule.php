<?php declare(strict_types=1);

namespace App\Tools\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;

/**
 * @implements Rule<InClassNode>
 */
final readonly class ContractsCarryOnlyScalarsRule implements Rule
{
    private const string CONTRACTS_NAMESPACE = '/^App\\\\(?<module>[A-Za-z0-9]+)\\\\Contracts\\\\/';
    private const string ALLOWED = 'Contracts carry only scalars, identifiers as strings, and lists of them or of the Contracts DTOs of their own module.';

    #[Override]
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        if (1 !== preg_match(self::CONTRACTS_NAMESPACE, $class->getName(), $match)) {
            return [];
        }

        $ownContracts = 'App\\'.$match['module'].'\\Contracts\\';

        if ($class->isEnum()) {
            return [$this->error(\sprintf('C2: %s is an enum. Only DTOs and the facade interface belong in Contracts.', $class->getName()), 'contractsForbiddenKind')];
        }

        return [
            ...$this->foreignAncestors($class, $ownContracts),
            ...($class->isInterface() ? $this->facadeSignatures($class, $ownContracts) : $this->dto($class, $ownContracts)),
        ];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function foreignAncestors(ClassReflection $class, string $ownContracts): array
    {
        $errors = [];
        foreach ([...$class->getParentClassesNames(), ...array_keys($class->getInterfaces())] as $ancestor) {
            if (!str_starts_with($ancestor, $ownContracts)) {
                $errors[] = $this->error(\sprintf('C2: %s extends or implements %s, which is not in %s.', $class->getName(), $ancestor, rtrim($ownContracts, '\\')), 'contractsForeignAncestor');
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function dto(ClassReflection $class, string $ownContracts): array
    {
        $errors = [];
        if (!$class->isFinal() || !$class->isReadOnly()) {
            $errors[] = $this->error(\sprintf('C2: %s must be a final readonly class.', $class->getName()), 'contractsNotFinalReadonly');
        }

        $parents = $class->getParentClassesNames();
        foreach ($class->getNativeReflection()->getProperties() as $property) {
            if (\in_array($property->getDeclaringClass()->getName(), $parents, true)) {
                continue;
            }

            $type = $class->getNativeProperty($property->getName())->getReadableType();
            if (!$this->allows($type, $ownContracts)) {
                $errors[] = $this->error(\sprintf('C2: %s::$%s is %s. %s', $class->getName(), $property->getName(), $type->describe(VerbosityLevel::typeOnly()), self::ALLOWED), 'contractsForbiddenType');
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function facadeSignatures(ClassReflection $class, string $ownContracts): array
    {
        $errors = [];
        foreach ($class->getNativeReflection()->getMethods() as $nativeMethod) {
            if ($nativeMethod->getDeclaringClass()->getName() !== $class->getName()) {
                continue;
            }

            $signature = $class->getNativeMethod($nativeMethod->getName())->getOnlyVariant();
            foreach ($signature->getParameters() as $parameter) {
                if (!$this->allows($parameter->getType(), $ownContracts)) {
                    $errors[] = $this->error(\sprintf('C2: %s::%s() takes $%s as %s. %s', $class->getName(), $nativeMethod->getName(), $parameter->getName(), $parameter->getType()->describe(VerbosityLevel::typeOnly()), self::ALLOWED), 'contractsForbiddenType');
                }
            }

            $returned = $signature->getReturnType();
            if (!$returned->isVoid()->yes() && !$this->allows($returned, $ownContracts)) {
                $errors[] = $this->error(\sprintf('C2: %s::%s() returns %s. %s', $class->getName(), $nativeMethod->getName(), $returned->describe(VerbosityLevel::typeOnly()), self::ALLOWED), 'contractsForbiddenType');
            }
        }

        return $errors;
    }

    private function allows(Type $type, string $ownContracts): bool
    {
        $type = TypeCombinator::removeNull($type);

        if ($type->isScalar()->yes()) {
            return true;
        }

        if ($type->isArray()->yes()) {
            return $this->allows($type->getIterableKeyType(), $ownContracts)
                && $this->allows($type->getIterableValueType(), $ownContracts);
        }

        if (!$type->isObject()->yes()) {
            return false;
        }

        $classNames = $type->getObjectClassNames();

        return [] !== $classNames
            && [] === array_filter($classNames, static fn (string $name): bool => !str_starts_with($name, $ownContracts));
    }

    private function error(string $message, string $identifier): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('crm.'.$identifier)->build();
    }
}
