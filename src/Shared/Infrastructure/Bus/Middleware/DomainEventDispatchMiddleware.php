<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Application\EventBus;
use App\Shared\Infrastructure\Bus\CommandTransaction;
use App\Shared\Infrastructure\Bus\ManagedAggregates;
use App\Shared\Infrastructure\Bus\MoreThanOneAggregateChanged;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Runs inside the transaction, after the handler: writes what the handler changed, takes the
 * events the aggregate recorded and publishes them in the order they were recorded. The handlers
 * of those events may change things in turn, so it goes on until a pass finds nothing to publish.
 */
final readonly class DomainEventDispatchMiddleware implements MiddlewareInterface
{
    // A chain of events that does not end is a bug that would otherwise hold the process forever.
    private const int MAX_PASSES = 10;

    public function __construct(
        private ManagedAggregates $aggregates,
        private ManagerRegistry $registry,
        private EventBus $events,
        private CommandTransaction $transaction,
    ) {
    }

    #[\Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $envelope = $stack->next()->handle($envelope, $stack);

        // Instances, not classes: two aggregates of one class are still two aggregates (Q3).
        $changed = new \SplObjectStorage();

        for ($pass = 1;; ++$pass) {
            // Before the flush: an aggregate that was removed is gone from the unit of work after it.
            $aggregates = $this->aggregates->all();
            $this->transaction->assertActive();
            $this->registry->getManager()->flush();

            $events = [];
            foreach ($aggregates as $aggregate) {
                $released = $aggregate->releaseEvents();
                if ([] === $released) {
                    continue;
                }

                $changed->offsetSet($aggregate);
                array_push($events, ...$released);
            }

            if ([] === $events) {
                return $envelope;
            }

            if (\count($changed) > 1) {
                throw MoreThanOneAggregateChanged::of(array_map(static fn (object $aggregate): string => $aggregate::class, iterator_to_array($changed, false)));
            }

            if ($pass > self::MAX_PASSES) {
                throw new \LogicException(\sprintf('The events of one command still caused new events after %d passes.', self::MAX_PASSES));
            }

            foreach ($events as $event) {
                $this->events->publish($event);
            }
        }
    }
}
