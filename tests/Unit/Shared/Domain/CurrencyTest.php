<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\UnknownCurrency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    public function test_a_currency_is_found_by_its_code(): void
    {
        self::assertSame(Currency::EUR, Currency::fromCode('EUR'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownCodes(): iterable
    {
        yield 'nothing' => [''];
        yield 'lower case' => ['eur'];
        yield 'a code that does not exist' => ['ABC'];
        yield 'a withdrawn currency' => ['HRK'];
        yield 'a fund' => ['CHE'];
        yield 'a precious metal' => ['XAU'];
        yield 'the testing code' => ['XTS'];
        yield 'no currency' => ['XXX'];
    }

    #[DataProvider('unknownCodes')]
    public function test_a_code_that_is_no_active_currency_is_rejected(string $code): void
    {
        try {
            Currency::fromCode($code);
        } catch (UnknownCurrency $failure) {
            self::assertSame('unknown-currency', $failure->failureCode);

            return;
        }

        self::fail('The code was accepted.');
    }
}
