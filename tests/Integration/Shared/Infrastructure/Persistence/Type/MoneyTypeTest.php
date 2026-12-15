<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Email;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Persistence\Type\MoneyType;
use App\Tests\Support\PersistenceTypeTestCase;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

final class MoneyTypeTest extends PersistenceTypeTestCase
{
    protected function typeName(): string
    {
        return MoneyType::NAME;
    }

    protected function columnType(): string
    {
        return 'JSONB';
    }

    public function test_money_survives_a_round_trip_through_the_database(): void
    {
        $money = $this->roundTrip(new Money(150000, Currency::EUR));

        self::assertInstanceOf(Money::class, $money);
        self::assertSame(150000, $money->amount);
        self::assertSame(Currency::EUR, $money->currency);
    }

    public function test_money_is_stored_as_an_amount_and_a_currency_in_one_jsonb_value(): void
    {
        $this->roundTrip(new Money(150000, Currency::EUR));

        self::assertSame('150000', $this->connection()->fetchOne("SELECT value->>'amount' FROM tests_typed"));
        self::assertSame('EUR', $this->connection()->fetchOne("SELECT value->>'currency' FROM tests_typed"));
        self::assertSame('jsonb', $this->connection()->fetchOne('SELECT pg_typeof(value)::text FROM tests_typed'));
    }

    public function test_null_is_stored_as_sql_null_and_read_as_null(): void
    {
        self::assertNull($this->roundTrip(null));
        self::assertNull($this->connection()->fetchOne('SELECT value FROM tests_typed'));
        self::assertSame(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM tests_typed WHERE value IS NULL'));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAmounts(): iterable
    {
        yield 'zero' => [0];
        yield 'one minor unit' => [1];
        yield 'a negative amount' => [-250];
        yield 'the largest amount' => [\PHP_INT_MAX];
        yield 'the smallest amount' => [\PHP_INT_MIN];
    }

    #[DataProvider('provideAmounts')]
    public function test_an_amount_survives_a_round_trip_exactly(int $amount): void
    {
        $money = $this->roundTrip(new Money($amount, Currency::PLN));

        self::assertInstanceOf(Money::class, $money);
        self::assertSame($amount, $money->amount);
        self::assertSame(Currency::PLN, $money->currency);
    }

    public function test_the_sql_declaration_is_jsonb(): void
    {
        self::assertSame('JSONB', $this->type()->getSQLDeclaration([], $this->platform()));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideValuesOfTheWrongType(): iterable
    {
        yield 'an integer' => [1500];
        yield 'a string' => ['1500 EUR'];
        yield 'an array' => [['amount' => 1500, 'currency' => 'EUR']];
        yield 'another value object' => [new Email('anna@example.com')];
    }

    #[DataProvider('provideValuesOfTheWrongType')]
    public function test_a_value_that_is_no_money_is_not_written(mixed $value): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToDatabaseValue($value, $this->platform());
    }

    public function test_a_value_of_the_wrong_type_is_not_read(): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToPHPValue(42, $this->platform());
    }

    public function test_a_stream_is_read_as_the_text_it_holds(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, '{"amount": 7, "currency": "EUR"}');
        rewind($stream);

        $money = $this->type()->convertToPHPValue($stream, $this->platform());

        self::assertInstanceOf(Money::class, $money);
        self::assertSame(7, $money->amount);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnreadableData(): iterable
    {
        yield 'a json value that is no object' => ['"150000 EUR"'];
        yield 'an empty object' => ['{}'];
        yield 'an array' => ['[150000, "EUR"]'];
        yield 'no currency' => ['{"amount": 150000}'];
        yield 'no amount' => ['{"currency": "EUR"}'];
        yield 'an amount that is a string' => ['{"amount": "150000", "currency": "EUR"}'];
        yield 'an amount that is a fraction' => ['{"amount": 1500.5, "currency": "EUR"}'];
        yield 'an amount beyond the integer range' => ['{"amount": 9223372036854775808, "currency": "EUR"}'];
        yield 'a currency that is a number' => ['{"amount": 1, "currency": 978}'];
        yield 'a currency nobody knows' => ['{"amount": 1, "currency": "XXQ"}'];
        yield 'a currency in lower case' => ['{"amount": 1, "currency": "eur"}'];
        yield 'nothing' => ['null'];
    }

    #[DataProvider('provideUnreadableData')]
    public function test_unreadable_data_in_the_column_is_a_conversion_exception_and_no_failure(string $json): void
    {
        $this->store($json);

        try {
            $this->read();
            self::fail('The value should not have been convertible.');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ValueNotConvertible::class, $exception);
        }
    }

    public function test_text_that_is_no_json_is_a_conversion_exception(): void
    {
        $this->expectException(ValueNotConvertible::class);

        $this->type()->convertToPHPValue('not json', $this->platform());
    }
}
