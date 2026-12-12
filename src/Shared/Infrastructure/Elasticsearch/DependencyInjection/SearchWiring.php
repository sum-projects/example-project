<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch\DependencyInjection;

use App\Shared\Infrastructure\Elasticsearch\SearchIndexSetup;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class SearchWiring
{
    public static function register(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(SearchIndexSetup::class)->addTag('shared.search_index_setup');
    }
}
