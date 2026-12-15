<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\EventBus;
use App\Shared\Application\UuidFactory;
use App\Shared\Domain\DomainEvent;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Shared\Infrastructure\Messaging\MessageIdStamp;
use App\Shared\Infrastructure\Messaging\Transports;
use Doctrine\DBAL\Connection;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final readonly class MessengerEventBus implements EventBus
{
    use UnwrapsHandlerFailure;

    public function __construct(
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $bus,
        private IntegrationEventTypes $integrationEvents,
        private Connection $connection,
        private UuidFactory $uuidFactory,
    ) {
    }

    #[Override]
    public function publish(object $event): void
    {
        if ($event instanceof DomainEvent) {
            $this->dispatchOn($this->bus, $event);

            return;
        }

        if (!$this->integrationEvents->knows($event::class)) {
            throw UnknownEvent::of($event);
        }

        if (!$this->connection->isTransactionActive()) {
            throw IntegrationEventOutsideTransaction::of($event);
        }

        $this->dispatchOn($this->bus, $event, [
            new TransportNamesStamp(Transports::OUTBOX),
            new MessageIdStamp($this->uuidFactory->create()),
        ]);
    }
}
