<?php declare(strict_types=1);

namespace App\Tests\Unit\Tools\PHPStan;

use App\Tools\PHPStan\ContractsCarryOnlyScalarsRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ContractsCarryOnlyScalarsRule>
 */
final class ContractsCarryOnlyScalarsRuleTest extends RuleTestCase
{
    use WritesSources;

    private const string ALLOWED = 'Contracts carry only scalars, identifiers as strings, and lists of them or of the Contracts DTOs of their own module.';

    #[Override]
    protected function getRule(): Rule
    {
        return new ContractsCarryOnlyScalarsRule();
    }

    public function test_a_final_readonly_dto_of_scalars_and_lists_of_its_modules_dtos_passes(): void
    {
        $this->analyse([$this->source('allowed_dto', <<<'PHP'
            namespace App\Sample\Contracts\Query;

            final readonly class SampleView
            {
                public function __construct(public string $id, public ?string $name, public int $amount, public float $ratio, public bool $active)
                {
                }
            }

            final readonly class SampleList
            {
                /**
                 * @param list<SampleView> $items
                 * @param list<string> $tags
                 */
                public function __construct(public array $items, public array $tags, public ?int $total)
                {
                }
            }
            PHP)], []);
    }

    public function test_a_dto_that_is_not_final_and_readonly_is_reported(): void
    {
        $this->analyse([$this->source('mutable_dto', <<<'PHP'
            namespace App\Sample\Contracts\Command;

            final class DoSomething
            {
                public function __construct(public string $id)
                {
                }
            }
            PHP)], [
            ['C2: App\Sample\Contracts\Command\DoSomething must be a final readonly class.', 5],
        ]);
    }

    public function test_a_property_of_a_type_from_outside_the_contracts_is_reported(): void
    {
        $this->analyse([$this->source('foreign_property', <<<'PHP'
            namespace App\Sample\Domain;

            final readonly class SampleId
            {
                public function __construct(public string $value)
                {
                }
            }

            namespace App\Other\Contracts\Query;

            final readonly class OtherView
            {
            }

            namespace App\Sample\Contracts\Query;

            final readonly class Leaky
            {
                /**
                 * @param list<\App\Other\Contracts\Query\OtherView> $others
                 */
                public function __construct(public \App\Sample\Domain\SampleId $id, public \DateTimeImmutable $at, public array $others, public array $untyped)
                {
                }
            }
            PHP)], [
            ['C2: App\Sample\Contracts\Query\Leaky::$id is App\Sample\Domain\SampleId. '.self::ALLOWED, 20],
            ['C2: App\Sample\Contracts\Query\Leaky::$at is DateTimeImmutable. '.self::ALLOWED, 20],
            ['C2: App\Sample\Contracts\Query\Leaky::$others is list<App\Other\Contracts\Query\OtherView>. '.self::ALLOWED, 20],
            ['C2: App\Sample\Contracts\Query\Leaky::$untyped is array. '.self::ALLOWED, 20],
        ]);
    }

    public function test_an_enum_is_reported(): void
    {
        $this->analyse([$this->source('enum', <<<'PHP'
            namespace App\Sample\Contracts;

            enum SampleStatus: string
            {
                case Open = 'open';
            }
            PHP)], [
            ['C2: App\Sample\Contracts\SampleStatus is an enum. Only DTOs and the facade interface belong in Contracts.', 5],
        ]);
    }

    public function test_a_property_a_dto_takes_from_a_trait_is_checked_in_the_dto(): void
    {
        $this->analyse([$this->source('trait_property', <<<'PHP'
            namespace App\Sample\Contracts\Query;

            trait Timestamped
            {
                public readonly \DateTimeImmutable $at;
            }

            final readonly class Stamped
            {
                use Timestamped;
            }
            PHP)], [
            ['C2: App\Sample\Contracts\Query\Stamped::$at is DateTimeImmutable. '.self::ALLOWED, 10],
        ]);
    }

    public function test_an_ancestor_from_outside_the_modules_contracts_is_reported(): void
    {
        $this->analyse([$this->source('foreign_ancestor', <<<'PHP'
            namespace App\Sample\Contracts\Command;

            final readonly class Stamped implements \JsonSerializable
            {
                public function jsonSerialize(): string
                {
                    return '';
                }
            }
            PHP)], [
            ['C2: App\Sample\Contracts\Command\Stamped extends or implements JsonSerializable, which is not in App\Sample\Contracts.', 5],
        ]);
    }

    public function test_a_facade_with_scalar_and_dto_signatures_passes(): void
    {
        $this->analyse([$this->source('allowed_facade', <<<'PHP'
            namespace App\Sample\Contracts\Dto;

            final readonly class SampleSummary
            {
                public function __construct(public string $id)
                {
                }
            }

            namespace App\Sample\Contracts;

            interface SampleApi
            {
                public function summary(string $id): ?Dto\SampleSummary;

                /**
                 * @param list<string> $ids
                 * @return list<Dto\SampleSummary>
                 */
                public function summaries(array $ids): array;

                public function touch(string $id): void;
            }
            PHP)], []);
    }

    public function test_a_facade_that_takes_or_returns_a_foreign_type_is_reported(): void
    {
        $this->analyse([$this->source('foreign_facade', <<<'PHP'
            namespace App\Sample\Contracts;

            interface LeakyApi
            {
                public function since(\DateTimeImmutable $moment): int;

                public function raw(string $id): object;
            }
            PHP)], [
            ['C2: App\Sample\Contracts\LeakyApi::since() takes $moment as DateTimeImmutable. '.self::ALLOWED, 5],
            ['C2: App\Sample\Contracts\LeakyApi::raw() returns object. '.self::ALLOWED, 5],
        ]);
    }

    public function test_a_class_outside_contracts_is_not_checked(): void
    {
        $this->analyse([$this->source('outside_contracts', <<<'PHP'
            namespace App\Sample\Application\Query;

            final class SampleHandler
            {
                public function __construct(public \DateTimeImmutable $at)
                {
                }
            }
            PHP)], []);
    }
}
