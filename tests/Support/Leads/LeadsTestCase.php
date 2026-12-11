<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The tests of the module through its contract: the commands and the queries on the buses, in a
 * transaction that is rolled back, at a time the test sets.
 */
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
     * What the bus throws at the dispatch, which the test then looks at; a dispatch that succeeds is a failure of the test.
     *
     * @param \Closure(): mixed $dispatch
     */
    protected function refusal(\Closure $dispatch): \Throwable
    {
        try {
            $dispatch();
        } catch (\Throwable $refusal) {
            return $refusal;
        }

        self::fail('The message should have been refused.');
    }

    /**
     * @return list<array{string, string}> the property and the message of each violation
     */
    protected static function violationsOf(ValidationFailed $failure): array
    {
        return array_map(static fn (Violation $violation): array => [$violation->property, $violation->message], $failure->violations);
    }
}
