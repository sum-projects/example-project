<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Failure;

use App\Shared\Application\Failure\ConcurrentModification;
use App\Shared\Domain\Failure\Conflict;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

final class ConcurrentModificationTest extends TestCase
{
    public function test_a_concurrent_modification_is_a_conflict(): void
    {
        self::assertTrue(new ReflectionClass(ConcurrentModification::class)->isSubclassOf(Conflict::class));
    }

    public function test_a_concurrent_modification_carries_the_concurrent_modification_code(): void
    {
        $failure = ConcurrentModification::duringWrite();

        self::assertSame('concurrent-modification', $failure->failureCode);
        self::assertSame(ConcurrentModification::CODE, $failure->failureCode);
    }

    public function test_a_concurrent_modification_keeps_the_previous_exception(): void
    {
        $lostLock = new RuntimeException('The optimistic lock failed.');

        self::assertSame($lostLock, ConcurrentModification::duringWrite($lostLock)->getPrevious());
    }

    public function test_a_concurrent_modification_without_a_cause_has_no_previous_exception(): void
    {
        self::assertNull(ConcurrentModification::duringWrite()->getPrevious());
    }
}
