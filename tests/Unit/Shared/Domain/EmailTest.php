<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Email;
use App\Shared\Domain\Failure\InvalidEmail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function test_an_address_is_normalised_to_lower_case_without_surrounding_whitespace(): void
    {
        self::assertSame('ada.lovelace@example.com', new Email(" Ada.Lovelace@Example.COM\n")->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedAddresses(): iterable
    {
        yield 'nothing' => [''];
        yield 'only whitespace' => ['  '];
        yield 'no at sign' => ['ada.example.com'];
        yield 'no local part' => ['@example.com'];
        yield 'no domain' => ['ada@'];
        yield 'a domain without a dot' => ['ada@localhost'];
        yield 'whitespace inside' => ['ada lovelace@example.com'];
        yield 'two addresses' => ['ada@example.com,bob@example.com'];
        yield 'a quoted local part' => ['"ada"@example.com'];
        yield 'a partly quoted local part' => ['ada."lovelace"@example.com'];
        yield 'a local part outside ASCII' => ['józef@example.com'];
        yield 'a domain outside ASCII' => ['ada@exämple.com'];
    }

    #[DataProvider('malformedAddresses')]
    public function test_a_malformed_address_is_rejected(string $value): void
    {
        try {
            new Email($value);
        } catch (InvalidEmail $failure) {
            self::assertSame('invalid-email', $failure->failureCode);

            return;
        }

        self::fail('The address was accepted.');
    }

    public function test_an_address_is_at_most_254_characters_long(): void
    {
        $domain = str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 57).'.com';

        self::assertSame(254, \strlen(new Email(str_repeat('a', 64).'@'.$domain)->value));

        $this->expectException(InvalidEmail::class);
        new Email(str_repeat('a', 64).'@'.$domain.'e');
    }

    public function test_the_failure_does_not_repeat_the_address(): void
    {
        try {
            new Email('ada lovelace@example.com');
        } catch (InvalidEmail $failure) {
            self::assertStringNotContainsString('lovelace', $failure->getMessage());

            return;
        }

        self::fail('The address was accepted.');
    }

    public function test_addresses_are_equal_by_their_normalised_value(): void
    {
        $email = new Email('ada@example.com');

        self::assertTrue($email->equals(new Email('ADA@example.com')));
        self::assertFalse($email->equals(new Email('bob@example.com')));
    }
}
