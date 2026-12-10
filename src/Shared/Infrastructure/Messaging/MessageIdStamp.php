<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Identifies one published integration event: given when it is published and kept on every
 * redelivery, as the header `id` of the wire format.
 */
final readonly class MessageIdStamp implements StampInterface
{
    public function __construct(public string $id)
    {
    }
}
