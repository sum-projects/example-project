<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

interface HealthCheck
{
    public function name(): string;

    public function isRequired(): bool;

    public function check(): HealthStatus;
}
