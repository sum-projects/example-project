<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\Failure\Failure;
use Closure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class UniqueIndexes
{
    /** @var array<non-empty-string, Closure(): Failure> */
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
                    throw new LogicException(\sprintf('The unique index "%s" is registered twice; registered again by %s. A name is unique across modules, and starts with the name of its table.', $index, $registry::class));
                }

                $failures[$index] = $failure;
            }
        }

        $this->failures = $failures;
    }

    public function failureOf(UniqueConstraintViolationException $violation): ?Failure
    {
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
