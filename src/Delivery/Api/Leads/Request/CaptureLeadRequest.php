<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Request;

/**
 * The shape and the types of the body; the rules on the values are those of the command.
 */
final readonly class CaptureLeadRequest
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $source,
        public ?string $companyName = null,
    ) {
    }
}
