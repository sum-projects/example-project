<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Uid;

use App\Shared\Application\UuidFactory;
use Override;
use Symfony\Component\Uid\Factory\UuidFactory as SymfonyFactory;

final readonly class SymfonyUuidFactory implements UuidFactory
{
    public function __construct(private SymfonyFactory $symfonyFactory)
    {
    }

    #[Override]
    public function create(): string
    {
        return $this->symfonyFactory->timeBased()->create()->toRfc4122();
    }
}
