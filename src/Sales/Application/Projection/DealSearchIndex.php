<?php declare(strict_types=1);

namespace App\Sales\Application\Projection;

interface DealSearchIndex
{
    public function put(DealDocument $document): void;

    public function rebuild(DealDocuments $source, bool $discardUnfinished): int;
}
