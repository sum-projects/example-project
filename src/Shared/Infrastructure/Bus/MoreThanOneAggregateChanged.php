<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

/**
 * More than one aggregate recorded events during one command (Q3).
 */
final class MoreThanOneAggregateChanged extends \LogicException
{
    /**
     * @param list<class-string> $aggregates
     */
    public static function of(array $aggregates): self
    {
        return new self(\sprintf('A command changes one aggregate, but these recorded events: %s.', implode(', ', $aggregates)));
    }
}
