<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Domain;

use App\Leads\Domain\LeadStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LeadStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'new' => ['new', false];
        yield 'contacted' => ['contacted', false];
        yield 'qualified' => ['qualified', false];
        yield 'converted' => ['converted', true];
        yield 'disqualified' => ['disqualified', true];
    }

    #[DataProvider('statuses')]
    public function test_only_converted_and_disqualified_are_terminal(string $value, bool $terminal): void
    {
        self::assertSame($terminal, LeadStatus::from($value)->isTerminal());
    }
}
