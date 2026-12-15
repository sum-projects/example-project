<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\Email;
use App\Shared\Domain\SalesRepId;
use App\Shared\Infrastructure\Persistence\Type\EmailType;
use App\Tests\Support\PersistenceTypeTestCase;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

final class EmailTypeTest extends PersistenceTypeTestCase
{
    protected function typeName(): string
    {
        return EmailType::NAME;
    }

    protected function columnType(): string
    {
        return 'VARCHAR(254)';
    }

    public function test_an_email_survives_a_round_trip_through_the_database(): void
    {
        $email = $this->roundTrip(new Email('Anna.Nowak@Example.com'));

        self::assertInstanceOf(Email::class, $email);
        self::assertSame('anna.nowak@example.com', $email->value);
    }

    public function test_an_email_is_stored_as_its_normalised_text(): void
    {
        $this->roundTrip(new Email('Anna@Example.com'));

        self::assertSame('anna@example.com', $this->stored());
    }

    public function test_null_is_stored_as_null_and_read_as_null(): void
    {
        self::assertNull($this->roundTrip(null));
        self::assertNull($this->stored());
    }

    public function test_the_longest_address_that_smtp_allows_fits_the_column(): void
    {
        $address = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 57).'.com';

        $email = $this->roundTrip(new Email($address));

        self::assertInstanceOf(Email::class, $email);
        self::assertSame($address, $email->value);
    }

    public function test_the_sql_declaration_is_a_string_of_the_longest_address(): void
    {
        self::assertSame('VARCHAR(254)', $this->type()->getSQLDeclaration([], $this->platform()));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideValuesOfTheWrongType(): iterable
    {
        yield 'a string' => ['anna@example.com'];
        yield 'an integer' => [1];
        yield 'another value object' => [SalesRepId::fromString('0199c3a0-7b1e-7c2d-9a4f-3b5d6e7f8091')];
    }

    #[DataProvider('provideValuesOfTheWrongType')]
    public function test_a_value_that_is_no_email_is_not_written(mixed $value): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToDatabaseValue($value, $this->platform());
    }

    public function test_a_value_of_the_wrong_type_is_not_read(): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToPHPValue(42, $this->platform());
    }

    public function test_unreadable_data_in_the_column_is_a_conversion_exception_that_does_not_repeat_the_value(): void
    {
        $this->store('secret.person at example.com');

        try {
            $this->read();
            self::fail('The value should not have been convertible.');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ValueNotConvertible::class, $exception);
            for ($e = $exception; null !== $e; $e = $e->getPrevious()) {
                self::assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }

    public function test_every_conversion_failure_is_a_doctrine_conversion_exception(): void
    {
        $this->store('');

        $this->expectException(ConversionException::class);

        $this->read();
    }
}
