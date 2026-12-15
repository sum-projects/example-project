<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\CommandBus;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerCommandBus implements CommandBus
{
    use UnwrapsHandlerFailure;

    public function __construct(
        #[Autowire(service: 'command.bus')]
        private MessageBusInterface $bus,
    ) {
    }

    #[Override]
    public function dispatch(object $command): void
    {
        $this->dispatchOn($this->bus, $command);
    }
}
