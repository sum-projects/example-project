<?php declare(strict_types=1);

namespace App\Shared\Application;

interface EventBus
{
    public function publish(object $event): void;
}
