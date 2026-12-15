<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Closure;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Throwable;

abstract class LeadsTestCase extends SharedKernelTestCase
{
    use ClockSensitiveTrait;
    use LeadsThroughTheBus;
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(LeadMother::CAPTURED_AT);
        $this->beginRollbackTransaction();
    }

    /**
     * @param Closure(): mixed $dispatch
     */
    protected function refusal(Closure $dispatch): Throwable
    {
        try {
            $dispatch();
        } catch (Throwable $refusal) {
            return $refusal;
        }

        self::fail('The message should have been refused.');
    }

    /**
     * @return list<array{string, string}>
     */
    protected static function violationsOf(ValidationFailed $failure): array
    {
        return array_map(static fn (Violation $violation): array => [$violation->property, $violation->message], $failure->violations);
    }
}
