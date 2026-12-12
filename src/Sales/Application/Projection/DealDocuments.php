<?php declare(strict_types=1);

namespace App\Sales\Application\Projection;

interface DealDocuments
{
    public function find(string $dealId): ?DealDocument;

    /**
     * @return iterable<DealDocument>
     */
    public function all(): iterable;
}
