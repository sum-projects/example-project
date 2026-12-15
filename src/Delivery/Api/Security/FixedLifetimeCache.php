<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use Override;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class FixedLifetimeCache implements CacheInterface
{
    public function __construct(
        private CacheInterface $pool,
        private int $lifetimeSeconds,
    ) {
    }

    /**
     * @param array<mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        return $this->pool->get($key, function (ItemInterface $item, bool &$save) use ($callback): mixed {
            $value = $callback($item, $save);
            $item->expiresAfter($this->lifetimeSeconds);

            return $value;
        }, $beta, $metadata);
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->pool->delete($key);
    }
}
