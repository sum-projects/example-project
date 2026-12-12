<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Domain;

use App\Customers\Domain\Failure\InvalidPersonName;
use App\Customers\Domain\PersonName;
use App\Tests\Support\Customers\CustomerTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PersonNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedNames(): iterable
    {
        yield from CustomerTexts::accepted(100);
    }

    #[DataProvider('acceptedNames')]
    public function test_both_parts_are_trimmed(string $value, string $trimmed): void
    {
        $withFirst = new PersonName($value, 'Nowak');
        $withLast = new PersonName('Ada', $value);

        self::assertSame($trimmed, $withFirst->firstName);
        self::assertSame('Nowak', $withFirst->lastName);
        self::assertSame('Ada', $withLast->firstName);
        self::assertSame($trimmed, $withLast->lastName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield from CustomerTexts::refused(100);
        yield from CustomerTexts::notUtf8();
        yield 'a tab inside' => ["A\tda"];
        yield 'a line break inside' => ["A\nda"];
    }

    #[DataProvider('refusedNames')]
    public function test_a_malformed_first_name_is_refused(string $value): void
    {
        self::assertRefused($value, 'Nowak');
    }

    #[DataProvider('refusedNames')]
    public function test_a_malformed_last_name_is_refused(string $value): void
    {
        self::assertRefused('Ada', $value);
    }

    public function test_names_are_equal_by_both_parts(): void
    {
        $name = new PersonName('Ada', 'Nowak');

        self::assertTrue($name->equals(new PersonName(' Ada', 'Nowak ')));
        self::assertFalse($name->equals(new PersonName('Eva', 'Nowak')));
        self::assertFalse($name->equals(new PersonName('Ada', 'Kowalska')));
    }

    private static function assertRefused(string $firstName, string $lastName): void
    {
        try {
            new PersonName($firstName, $lastName);
        } catch (InvalidPersonName $failure) {
            self::assertSame('invalid-person-name', $failure->failureCode);
            self::assertSame(
                'A first and a last name have 1 to 100 characters each, none of them a control character.',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('The name was accepted.');
    }
}
