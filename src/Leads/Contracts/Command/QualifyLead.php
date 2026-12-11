<?php declare(strict_types=1);

namespace App\Leads\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class QualifyLead
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $leadId,
        #[Assert\Positive]
        public int $estimatedValueAmount,
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: '/^[A-Z]{3}$/D')]
        public string $estimatedValueCurrency,
    ) {
    }
}
