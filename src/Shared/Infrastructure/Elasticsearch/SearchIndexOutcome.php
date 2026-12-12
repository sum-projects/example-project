<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

final readonly class SearchIndexOutcome
{
    public function __construct(
        public SearchIndexState $state,
        public int $filled = 0,
    ) {
    }
}
