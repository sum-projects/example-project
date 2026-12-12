<?php declare(strict_types=1);

namespace App\Sales\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListDeals
{
    public function __construct(
        #[Assert\Choice(choices: ['discovery', 'proposal', 'negotiation', 'won', 'lost'])]
        public ?string $stage = null,
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public ?string $customerId = null,
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public ?string $ownerId = null,
        #[Assert\Range(min: 1, max: 1_000_000)]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 100)]
        public int $perPage = 20,
    ) {
    }
}
