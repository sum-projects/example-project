<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\Failure\Failure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The unique indexes of the application that stand for a failure, collected from every module.
 */
final readonly class UniqueIndexes
{
    /** @var array<non-empty-string, \Closure(): Failure> */
    private array $failures;

    /**
     * @param iterable<UniqueIndexFailures> $registries
     */
    public function __construct(#[AutowireIterator('shared.unique_index_failures')] iterable $registries)
    {
        $failures = [];

        foreach ($registries as $registry) {
            foreach ($registry->failures() as $index => $failure) {
                if (isset($failures[$index])) {
                    throw new \LogicException(\sprintf('The unique index "%s" is registered twice; registered again by %s. A name is unique across modules, and starts with the name of its table.', $index, $registry::class));
                }

                $failures[$index] = $failure;
            }
        }

        $this->failures = $failures;
    }

    /**
     * The failure of the index that the violation names, or null when nobody registered it.
     */
    public function failureOf(UniqueConstraintViolationException $violation): ?Failure
    {
        // Only the first line: PostgreSQL repeats the offending values on the lines after it.
        $first = strtok($violation->getMessage(), "\n");
        if (false === $first) {
            return null;
        }

        foreach ($this->failures as $index => $failure) {
            if (str_contains($first, '"'.$index.'"')) {
                return $failure();
            }
        }

        return null;
    }
}
