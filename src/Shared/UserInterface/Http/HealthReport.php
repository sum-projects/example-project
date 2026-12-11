<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http;

final readonly class HealthReport
{
    /**
     * @param array<string, string> $checks
     */
    public function __construct(
        public string $status,
        public array $checks,
    ) {
    }
}
