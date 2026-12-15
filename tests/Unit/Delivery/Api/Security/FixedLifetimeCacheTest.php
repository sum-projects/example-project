<?php declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Api\Security;

use App\Delivery\Api\Security\FixedLifetimeCache;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Cache\ItemInterface;

final class FixedLifetimeCacheTest extends TestCase
{
    private const int LIFETIME_SECONDS = 600;
    private const int LIFETIME_THE_PROVIDER_ASKS_FOR = 3600;

    private MockClock $clock;
    private FixedLifetimeCache $cache;
    private int $computations = 0;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-13 12:00:00');
        $this->cache = new FixedLifetimeCache(new ArrayAdapter(clock: $this->clock), self::LIFETIME_SECONDS);
    }

    public function test_an_entry_is_served_from_the_cache_within_its_fixed_lifetime_whatever_the_provider_asks_for(): void
    {
        $this->keys();
        $this->clock->sleep(self::LIFETIME_SECONDS - 1);

        self::assertSame('keys-1', $this->keys());
        self::assertSame(1, $this->computations);
    }

    public function test_an_entry_expires_after_the_fixed_lifetime_even_when_the_provider_asks_for_longer(): void
    {
        $this->keys();
        $this->clock->sleep(self::LIFETIME_SECONDS + 1);

        self::assertSame('keys-2', $this->keys());
        self::assertSame(2, $this->computations);
    }

    public function test_a_deleted_entry_is_computed_again(): void
    {
        $this->keys();

        self::assertTrue($this->cache->delete('keys'));

        self::assertSame('keys-2', $this->keys());
    }

    private function keys(): string
    {
        return $this->cache->get('keys', function (ItemInterface $item): string {
            $item->expiresAfter(self::LIFETIME_THE_PROVIDER_ASKS_FOR);
            ++$this->computations;

            return 'keys-'.$this->computations;
        });
    }
}
