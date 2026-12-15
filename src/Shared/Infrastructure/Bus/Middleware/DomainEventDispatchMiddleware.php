<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Middleware;

use App\Shared\Application\EventBus;
use App\Shared\Infrastructure\Bus\CommandTransaction;
use App\Shared\Infrastructure\Bus\ManagedAggregates;
use App\Shared\Infrastructure\Bus\MoreThanOneAggregateChanged;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Override;
use SplObjectStorage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final readonly class DomainEventDispatchMiddleware implements MiddlewareInterface
{
    private const int MAX_PASSES = 10;

    public function __construct(
        private ManagedAggregates $aggregates,
        private ManagerRegistry $registry,
        private EventBus $events,
        private CommandTransaction $transaction,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $envelope = $stack->next()->handle($envelope, $stack);

        $changed = new SplObjectStorage();

        for ($pass = 1;; ++$pass) {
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
                throw new LogicException(\sprintf('The events of one command still caused new events after %d passes.', self::MAX_PASSES));
            }

            foreach ($events as $event) {
                $this->events->publish($event);
            }
        }
    }
}
