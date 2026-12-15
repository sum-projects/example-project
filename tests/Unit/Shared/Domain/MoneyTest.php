<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\CurrencyMismatch;
use App\Shared\Domain\Money;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class MoneyTest extends TestCase
{
    public function test_money_is_an_amount_in_minor_units_and_a_currency(): void
    {
        $money = new Money(150000, Currency::EUR);

        self::assertSame(150000, $money->amount);
        self::assertSame(Currency::EUR, $money->currency);
    }

    public function test_adding_returns_the_sum_and_leaves_both_operands_unchanged(): void
    {
        $augend = new Money(1000, Currency::EUR);
        $addend = new Money(250, Currency::EUR);

        $sum = $augend->add($addend);

        self::assertSame(1250, $sum->amount);
        self::assertSame(Currency::EUR, $sum->currency);
        self::assertSame(1000, $augend->amount);
        self::assertSame(250, $addend->amount);
    }

    public function test_subtracting_may_go_below_zero(): void
    {
        $difference = new Money(250, Currency::EUR)->subtract(new Money(1000, Currency::EUR));

        self::assertSame(-750, $difference->amount);
        self::assertSame(Currency::EUR, $difference->currency);
    }

    public function test_a_sum_beyond_the_integer_range_fails_instead_of_losing_precision(): void
    {
        $this->expectException(TypeError::class);

        new Money(\PHP_INT_MAX, Currency::EUR)->add(new Money(1, Currency::EUR));
    }

    public function test_amounts_of_one_currency_are_ordered(): void
    {
        $money = new Money(100, Currency::EUR);

        self::assertSame(-1, $money->compareTo(new Money(101, Currency::EUR)));
        self::assertSame(0, $money->compareTo(new Money(100, Currency::EUR)));
        self::assertSame(1, $money->compareTo(new Money(99, Currency::EUR)));
    }

    /**
     * @return iterable<string, array{Closure(Money, Money): mixed}>
     */
    public static function operationsWithinOneCurrency(): iterable
    {
        yield 'adding' => [static fn (Money $a, Money $b): Money => $a->add($b)];
        yield 'subtracting' => [static fn (Money $a, Money $b): Money => $a->subtract($b)];
        yield 'comparing' => [static fn (Money $a, Money $b): int => $a->compareTo($b)];
    }

    /**
     * @param Closure(Money, Money): mixed $operation
     */
    #[DataProvider('operationsWithinOneCurrency')]
    public function test_an_operation_on_two_currencies_is_rejected(Closure $operation): void
    {
        try {
            $operation(new Money(100, Currency::EUR), new Money(100, Currency::PLN));
        } catch (CurrencyMismatch $failure) {
            self::assertSame('currency-mismatch', $failure->failureCode);
            self::assertSame('An amount in EUR was expected, PLN was given.', $failure->getMessage());

            return;
        }

        self::fail('The operation was accepted.');
    }

    public function test_only_an_amount_above_zero_is_positive(): void
    {
        self::assertTrue(new Money(1, Currency::EUR)->isPositive());
        self::assertFalse(new Money(0, Currency::EUR)->isPositive());
        self::assertFalse(new Money(-1, Currency::EUR)->isPositive());
    }

    public function test_money_is_equal_by_amount_and_currency(): void
    {
        $money = new Money(100, Currency::EUR);

        self::assertTrue($money->equals(new Money(100, Currency::EUR)));
        self::assertFalse($money->equals(new Money(101, Currency::EUR)));
        self::assertFalse($money->equals(new Money(100, Currency::PLN)));
    }
}
