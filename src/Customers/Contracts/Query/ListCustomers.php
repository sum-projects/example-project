<?php declare(strict_types=1);

namespace App\Customers\Contracts\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListCustomers
{
    public function __construct(
        #[Assert\Choice(choices: ['active', 'archived'])]
        public ?string $status = null,
        #[Assert\Range(min: 1, max: 1_000_000)]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 100)]
        public int $perPage = 20,
    ) {
    }
}
