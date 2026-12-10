<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Health;

interface HealthCheck
{
    /**
     * The key of the check in the answer of /health: database, redis, elasticsearch or rabbitmq.
     */
    public function name(): string;

    /**
     * Whether the API can serve no request without the service. Only a required check that
     * fails makes the whole answer a failure.
     */
    public function isRequired(): bool;

    public function check(): HealthStatus;
}
