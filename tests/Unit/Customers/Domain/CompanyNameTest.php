<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Domain;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\Failure\InvalidCompanyName;
use App\Tests\Support\Customers\CustomerTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompanyNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedValues(): iterable
    {
        yield from CustomerTexts::accepted(200);
    }

    #[DataProvider('acceptedValues')]
    public function test_a_company_name_is_trimmed(string $value, string $trimmed): void
    {
        self::assertSame($trimmed, new CompanyName($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield from CustomerTexts::refused(200);
        yield from CustomerTexts::notUtf8();
        yield 'a tab inside' => ["A\tda"];
        yield 'a line break inside' => ["A\nda"];
    }

    #[DataProvider('refusedValues')]
    public function test_a_malformed_company_name_is_refused(string $value): void
    {
        try {
            new CompanyName($value);
        } catch (InvalidCompanyName $failure) {
            self::assertSame('invalid-company-name', $failure->failureCode);
            self::assertSame(
                'A company name has 1 to 200 characters, none of them a control character.',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_a_company_name_is_equal_by_value(): void
    {
        $value = new CompanyName('Example');

        self::assertTrue($value->equals(new CompanyName(' Example ')));
        self::assertFalse($value->equals(new CompanyName('Another example')));
    }
}
