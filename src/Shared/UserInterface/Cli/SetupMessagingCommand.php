<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Cli;

use App\Shared\Infrastructure\Messaging\TopologySetup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'shared:messaging:setup', description: 'Declare the exchanges, queues and bindings on the message broker')]
final readonly class SetupMessagingCommand
{
    public function __construct(private TopologySetup $topology)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $transports = $this->topology->setUp();
        $io->success(\sprintf('Declared the topology of %d transports: %s.', \count($transports), implode(', ', $transports)));

        return Command::SUCCESS;
    }
}
