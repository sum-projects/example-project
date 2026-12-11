<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

final readonly class IsolationView
{
    public function __construct(
        public string $isolationLevel,
        public string $readOnly,
    ) {
    }
}
