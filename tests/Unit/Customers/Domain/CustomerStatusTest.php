<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Domain;

use App\Customers\Domain\CustomerStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CustomerStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{string, CustomerStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'active' => ['active', CustomerStatus::Active];
        yield 'archived' => ['archived', CustomerStatus::Archived];
    }

    #[DataProvider('statuses')]
    public function test_a_status_is_stored_and_shown_as_its_lower_case_name(string $value, CustomerStatus $status): void
    {
        self::assertSame($status, CustomerStatus::from($value));
    }
}
