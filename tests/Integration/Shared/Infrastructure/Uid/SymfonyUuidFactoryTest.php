<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Uid;

use App\Shared\Application\UuidFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SymfonyUuidFactoryTest extends KernelTestCase
{
    public function test_it_creates_a_lower_case_uuid_version_7(): void
    {
        $uuid = $this->factory()->create();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
    }

    public function test_two_calls_create_different_increasing_values(): void
    {
        $factory = $this->factory();

        $first = $factory->create();
        $second = $factory->create();

        self::assertNotSame($first, $second);
        self::assertGreaterThan($first, $second);
    }

    private function factory(): UuidFactory
    {
        return self::getContainer()->get(UuidFactory::class);
    }
}
