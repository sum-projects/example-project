<?php declare(strict_types=1);

namespace App\Tools\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Throwable;

/**
 * @implements Rule<InClassNode>
 */
final readonly class InnerLayerClassesAreReadonlyRule implements Rule
{
    private const string INNER_LAYER = '/^App\\\\[A-Za-z0-9]+\\\\(Domain|Application|Contracts)\\\\/';
    private const string CHANNEL_DTO = '/^App\\\\Delivery\\\\[A-Za-z0-9]+\\\\[A-Za-z0-9]+\\\\(Request|Response)\\\\/';
    private const string AGGREGATE_ROOT = \App\Shared\Domain\AggregateRoot::class;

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
        $name = $class->getName();

        if (!$class->isClass() || $class->isReadOnly()) {
            return [];
        }

        if (1 !== preg_match(self::INNER_LAYER, $name) && 1 !== preg_match(self::CHANNEL_DTO, $name)) {
            return [];
        }

        if (self::AGGREGATE_ROOT === $name || $class->isSubclassOf(self::AGGREGATE_ROOT) || $class->implementsInterface(Throwable::class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('D2: %s must be a readonly class. In Domain, Application, Contracts and a channel\'s Request and Response, only an aggregate and an exception may be mutable.', $name))
                ->identifier('crm.classNotReadonly')
                ->build(),
        ];
    }
}
