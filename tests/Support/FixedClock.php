<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\Clock;
use DateTimeImmutable;
use Override;

final readonly class FixedClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $now)
    {
        $this->now = new DateTimeImmutable($now);
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
