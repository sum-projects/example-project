<?php declare(strict_types=1);

namespace App\Leads\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListLeads
{
    public function __construct(
        #[Assert\Choice(choices: ['new', 'contacted', 'qualified', 'converted', 'disqualified'])]
        public ?string $status = null,
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public ?string $ownerId = null,
        #[Assert\Choice(choices: ['website', 'referral', 'event', 'cold_call', 'other'])]
        public ?string $source = null,
        #[Assert\Range(min: 1, max: 1_000_000)]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 100)]
        public int $perPage = 20,
    ) {
    }
}
