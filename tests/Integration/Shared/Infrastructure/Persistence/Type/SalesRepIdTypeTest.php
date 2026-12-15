<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Persistence\Type;

use App\Shared\Domain\SalesRepId;
use App\Shared\Infrastructure\Persistence\Type\SalesRepIdType;
use App\Tests\Support\PersistenceTypeTestCase;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

final class SalesRepIdTypeTest extends PersistenceTypeTestCase
{
    private const string ID = '0199c3a0-7b1e-7c2d-9a4f-3b5d6e7f8091';
    private const string PROVIDER_ISSUED_ID = '3f2b8c1e-5d4a-4e6f-8a9b-0c1d2e3f4a5b';

    protected function typeName(): string
    {
        return SalesRepIdType::NAME;
    }

    protected function columnType(): string
    {
        return 'UUID';
    }

    public function test_an_identifier_survives_a_round_trip_through_the_database(): void
    {
        $id = $this->roundTrip(SalesRepId::fromString(self::ID));

        self::assertInstanceOf(SalesRepId::class, $id);
        self::assertSame(self::ID, $id->value);
    }

    public function test_an_identifier_is_stored_in_a_native_uuid_column(): void
    {
        $this->roundTrip(SalesRepId::fromString(self::ID));

        self::assertSame('uuid', $this->connection()->fetchOne('SELECT pg_typeof(value)::text FROM tests_typed'));
        self::assertSame(self::ID, $this->stored());
    }

    public function test_null_is_stored_as_null_and_read_as_null(): void
    {
        self::assertNull($this->roundTrip(null));
        self::assertNull($this->stored());
    }

    public function test_the_sql_declaration_is_a_uuid(): void
    {
        self::assertSame('UUID', $this->type()->getSQLDeclaration([], $this->platform()));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideValuesOfTheWrongType(): iterable
    {
        yield 'a string' => [self::ID];
        yield 'an integer' => [1];
    }

    #[DataProvider('provideValuesOfTheWrongType')]
    public function test_a_value_that_is_no_identifier_is_not_written(mixed $value): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToDatabaseValue($value, $this->platform());
    }

    public function test_a_value_of_the_wrong_type_is_not_read(): void
    {
        $this->expectException(InvalidType::class);

        $this->type()->convertToPHPValue(42, $this->platform());
    }

    public function test_a_uuid_of_another_version_in_the_column_is_read_because_the_provider_owns_the_identifier(): void
    {
        $this->store(self::PROVIDER_ISSUED_ID);

        $id = $this->read();

        self::assertInstanceOf(SalesRepId::class, $id);
        self::assertSame(self::PROVIDER_ISSUED_ID, $id->value);
    }

    public function test_the_nil_uuid_in_the_column_is_a_conversion_exception_and_no_failure(): void
    {
        $this->store('00000000-0000-0000-0000-000000000000');

        try {
            $this->read();
            self::fail('The value should not have been convertible.');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ValueNotConvertible::class, $exception);
        }
    }
}
