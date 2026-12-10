<?php declare(strict_types=1);

namespace App\Shared\Domain;

interface Clock
{
    /**
     * The current time, in UTC.
     */
    public function now(): \DateTimeImmutable;
}
