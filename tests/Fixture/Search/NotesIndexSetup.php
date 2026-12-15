<?php declare(strict_types=1);

namespace App\Tests\Fixture\Search;

use App\Shared\Infrastructure\Elasticsearch\SearchIndexOutcome;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexSetup;
use App\Shared\Infrastructure\Elasticsearch\SearchIndexState;
use Override;

final class NotesIndexSetup implements SearchIndexSetup
{
    public const int DOCUMENTS_FILLED = 3;

    private bool $created = false;

    #[Override]
    public function name(): string
    {
        return 'tests_notes';
    }

    #[Override]
    public function setUp(): SearchIndexOutcome
    {
        if ($this->created) {
            return new SearchIndexOutcome(SearchIndexState::UpToDate);
        }

        $this->created = true;

        return new SearchIndexOutcome(SearchIndexState::Created, self::DOCUMENTS_FILLED);
    }
}
