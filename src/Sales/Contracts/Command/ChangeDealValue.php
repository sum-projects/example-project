<?php declare(strict_types=1);

namespace App\Sales\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangeDealValue
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $dealId,
        #[Assert\Positive]
        public int $valueAmount,
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: '/^[A-Z]{3}$/D')]
        public string $valueCurrency,
    ) {
    }
}
