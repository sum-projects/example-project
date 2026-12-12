<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

interface SearchIndexSetup
{
    public function name(): string;

    public function setUp(): SearchIndexOutcome;
}
