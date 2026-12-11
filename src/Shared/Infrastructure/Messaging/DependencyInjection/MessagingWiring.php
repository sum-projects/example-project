<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging\DependencyInjection;

use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class MessagingWiring
{
    public static function register(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(IntegrationEventMap::class)->addTag('shared.integration_event_map');
    }
}
