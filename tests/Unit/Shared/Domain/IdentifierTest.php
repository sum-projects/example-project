<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Shared\Domain\Identifier;
use App\Shared\Domain\SalesRepId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifierTest extends TestCase
{
    private const string UUID = '0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b';

    public function test_an_identifier_keeps_the_uuid_it_was_built_from(): void
    {
        self::assertSame(self::UUID, SalesRepId::fromString(self::UUID)->value);
    }

    public function test_an_identifier_is_normalised_to_lower_case(): void
    {
        self::assertSame(self::UUID, SalesRepId::fromString(strtoupper(self::UUID))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function variants(): iterable
    {
        yield 'variant 8' => ['0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b'];
        yield 'variant 9' => ['0193a1b2-c3d4-7e5f-9a6b-7c8d9e0f1a2b'];
        yield 'variant a' => ['0193a1b2-c3d4-7e5f-aa6b-7c8d9e0f1a2b'];
        yield 'variant b' => ['0193a1b2-c3d4-7e5f-ba6b-7c8d9e0f1a2b'];
    }

    #[DataProvider('variants')]
    public function test_every_rfc_variant_of_a_uuid_v7_is_accepted(string $value): void
    {
        self::assertSame($value, SalesRepId::fromString($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedValues(): iterable
    {
        yield 'nothing' => [''];
        yield 'a word' => ['lead'];
        yield 'a UUID v4' => ['0193a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b'];
        yield 'another variant' => ['0193a1b2-c3d4-7e5f-ca6b-7c8d9e0f1a2b'];
        yield 'no hyphens' => ['0193a1b2c3d47e5f8a6b7c8d9e0f1a2b'];
        yield 'a digit that is not hexadecimal' => ['0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2g'];
        yield 'text before it' => ['x'.self::UUID];
        yield 'text after it' => [self::UUID.'x'];
        yield 'a trailing newline' => [self::UUID."\n"];
    }

    #[DataProvider('malformedValues')]
    public function test_anything_but_a_uuid_v7_is_rejected(string $value): void
    {
        try {
            SalesRepId::fromString($value);
        } catch (InvalidIdentifier $failure) {
            self::assertSame('invalid-identifier', $failure->failureCode);

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_an_identifier_converts_to_its_value(): void
    {
        self::assertSame(self::UUID, (string) SalesRepId::fromString(self::UUID));
    }

    public function test_identifiers_of_one_kind_are_equal_by_value(): void
    {
        $id = SalesRepId::fromString(self::UUID);

        self::assertTrue($id->equals(SalesRepId::fromString(self::UUID)));
        self::assertFalse($id->equals(SalesRepId::fromString('0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2c')));
    }

    public function test_identifiers_of_different_kinds_are_never_equal(): void
    {
        $id = SalesRepId::fromString(self::UUID);
        $other = OtherId::fromString(self::UUID);

        self::assertFalse($id->equals($other));
        self::assertFalse($other->equals($id));
    }
}

/**
 * @internal
 */
final readonly class OtherId extends Identifier
{
}
