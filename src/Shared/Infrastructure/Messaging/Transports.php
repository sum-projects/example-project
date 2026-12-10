<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

/**
 * The names of the transports that belong to no module, as configured in
 * src/Shared/config/packages/messenger.yaml.
 */
final readonly class Transports
{
    public const string OUTBOX = 'outbox';
    public const string EVENTS = 'events';
    public const string FAILED = 'failed';
}
