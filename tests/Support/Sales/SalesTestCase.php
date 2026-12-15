<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use Closure;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Throwable;

abstract class SalesTestCase extends SharedKernelTestCase
{
    use ClockSensitiveTrait;
    use RollsBackTransaction;
    use SalesThroughTheBus;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(LeadMother::CLOSED_AT);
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
}
