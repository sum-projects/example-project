<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class FindNoteWithWrongResult
{
    public function __construct(
        #[Assert\Uuid]
        public string $id,
    ) {
    }
}
