<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

/**
 * Implemented in a module's Infrastructure/Messaging by the module that publishes integration
 * events. A map is a service like any other; the container finds it by this interface.
 */
interface IntegrationEventMap
{
    /**
     * The stable name of each event the module publishes, `<module>.<event>.v<version>`, and its class.
     *
     * @return array<non-empty-string, class-string>
     */
    public function events(): array;
}
