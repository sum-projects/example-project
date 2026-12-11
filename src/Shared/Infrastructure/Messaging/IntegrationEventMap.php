<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

interface IntegrationEventMap
{
    /**
     * @return array<non-empty-string, class-string>
     */
    public function events(): array;
}
