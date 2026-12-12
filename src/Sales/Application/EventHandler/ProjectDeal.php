<?php declare(strict_types=1);

namespace App\Sales\Application\EventHandler;

use App\Sales\Application\Projection\DealDocuments;
use App\Sales\Application\Projection\DealProjectionDue;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Shared\Application\EventHandler;

final readonly class ProjectDeal implements EventHandler
{
    public function __construct(
        private DealDocuments $documents,
        private DealSearchIndex $index,
    ) {
    }

    public function __invoke(DealProjectionDue $message): void
    {
        $currentState = $this->documents->find($message->dealId);

        if (null !== $currentState) {
            $this->index->put($currentState);
        }
    }
}
