<?php declare(strict_types=1);

namespace App\Leads\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetLead
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $leadId,
    ) {
    }
}
