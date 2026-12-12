<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class SearchIndexes
{
    /**
     * @param iterable<SearchIndexSetup> $setups
     */
    public function __construct(#[AutowireIterator('shared.search_index_setup')] private iterable $setups)
    {
    }

    /**
     * @return array<string, SearchIndexOutcome>
     */
    public function setUpAll(): array
    {
        $states = [];

        foreach ($this->setups as $setup) {
            $states[$setup->name()] = $setup->setUp();
        }

        return $states;
    }
}
