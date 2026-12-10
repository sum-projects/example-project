<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class WriteNote
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $id,
        #[Assert\NotBlank]
        #[Assert\Length(max: 20)]
        public string $text,
    ) {
    }
}
