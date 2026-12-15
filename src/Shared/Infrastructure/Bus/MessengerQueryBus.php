<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\QueryBus;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final readonly class MessengerQueryBus implements QueryBus
{
    use UnwrapsHandlerFailure;

    public function __construct(
        #[Autowire(service: 'query.bus')]
        private MessageBusInterface $bus,
    ) {
    }

    #[Override]
    public function ask(object $query, string $resultType): object
    {
        $result = $this->dispatchOn($this->bus, $query)->last(HandledStamp::class)?->getResult();

        if (!$result instanceof $resultType) {
            throw UnexpectedQueryResult::of($query, $resultType, $result);
        }

        return $result;
    }
}
