<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

final readonly class Transports
{
    public const string OUTBOX = 'outbox';
    public const string EVENTS = 'events';
    public const string FAILED = 'failed';
}
