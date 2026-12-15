<?php declare(strict_types=1);

namespace App\Tests\Fixture\Search;

use App\Shared\Infrastructure\Elasticsearch\SearchIndexOutcome;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexSetup;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexState;
use Override;

final readonly class OutdatedNotesIndexSetup implements SearchIndexSetup
{
    #[Override]
    public function name(): string
    {
        return 'tests_outdated_notes';
    }

    #[Override]
    public function setUp(): SearchIndexOutcome
    {
        return new SearchIndexOutcome(SearchIndexState::Outdated);
    }
}
