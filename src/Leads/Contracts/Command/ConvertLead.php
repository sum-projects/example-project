<?php declare(strict_types=1);

namespace App\Leads\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConvertLead
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $leadId,
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $customerId,
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $dealId,
    ) {
    }
}
