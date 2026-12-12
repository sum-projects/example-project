<?php declare(strict_types=1);

namespace App\Sales\UserInterface\Cli;

use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealSearchIndex;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'sales:deals:reindex', description: 'Rebuild the deals search index from the deals table')]
final readonly class ReindexDealsCommand
{
    public function __construct(
        private DealSearchIndex $index,
        private DealDocuments $documents,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Delete the indexes of an unfinished rebuild first')]
        bool $discardUnfinished = false,
    ): int {
        $count = $this->index->rebuild($this->documents, $discardUnfinished);
        $io->success(\sprintf('Indexed %d deals.', $count));

        return Command::SUCCESS;
    }
}
