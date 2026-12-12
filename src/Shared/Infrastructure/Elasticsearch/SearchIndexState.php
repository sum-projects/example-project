<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

enum SearchIndexState: string
{
    case Created = 'created';
    case UpToDate = 'up to date';
    case Outdated = 'outdated';
}
