<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Cli;

use App\Shared\Infrastructure\Elasticsearch\SearchIndexes;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexOutcome;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexState;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'shared:search:setup', description: 'Create the search indexes that are missing and report the outdated ones')]
final readonly class SetupSearchCommand
{
    public function __construct(private SearchIndexes $indexes)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $states = $this->indexes->setUpAll();

        foreach ($states as $name => $outcome) {
            $io->writeln(\sprintf('%s: %s%s', $name, $outcome->state->value, SearchIndexState::Created === $outcome->state ? \sprintf(', filled with %d documents', $outcome->filled) : ''));
        }

        if ([] !== array_filter($states, static fn (SearchIndexOutcome $outcome): bool => SearchIndexState::Outdated === $outcome->state)) {
            $io->warning('An index has an older mapping than the code. Rebuild it to complete the change.');

            return Command::SUCCESS;
        }

        $io->success(\sprintf('Set up %d search indexes.', \count($states)));

        return Command::SUCCESS;
    }
}
