<?php declare(strict_types=1);

namespace App\Sales\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetDeal
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $dealId,
    ) {
    }
}
