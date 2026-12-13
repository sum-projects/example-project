<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Shared\Domain\SalesRepId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalesRepIdTest extends TestCase
{
    private const string UUID_V4 = '9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7f8';

    /**
     * @return iterable<string, array{string}>
     */
    public static function uuidsOfEveryVersion(): iterable
    {
        yield 'a UUID v1' => ['c232ab00-9414-11ec-b3c8-9e6bdeced846'];
        yield 'a UUID v2' => ['000003e8-9414-21ec-8000-9e6bdeced846'];
        yield 'a UUID v3' => ['5df41881-3aed-3515-88a7-2f4a814cf09e'];
        yield 'a UUID v4' => [self::UUID_V4];
        yield 'a UUID v5' => ['2ed6657d-e927-568b-95e1-2665a8aea6a2'];
        yield 'a UUID v6' => ['1ec9414c-232a-6b00-b3c8-9e6bdeced846'];
        yield 'a UUID v7' => ['0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b'];
        yield 'a UUID v8' => ['2489e9ad-2ee2-8e00-8ec9-32d5f69181c0'];
    }

    #[DataProvider('uuidsOfEveryVersion')]
    public function test_a_uuid_of_any_version_is_accepted(string $value): void
    {
        self::assertSame($value, SalesRepId::fromString($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function variants(): iterable
    {
        yield 'variant 8' => ['9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7f8'];
        yield 'variant 9' => ['9f1c2b3a-4d5e-4f60-9172-a3b4c5d6e7f8'];
        yield 'variant a' => ['9f1c2b3a-4d5e-4f60-a172-a3b4c5d6e7f8'];
        yield 'variant b' => ['9f1c2b3a-4d5e-4f60-b172-a3b4c5d6e7f8'];
    }

    #[DataProvider('variants')]
    public function test_every_rfc_variant_is_accepted(string $value): void
    {
        self::assertSame($value, SalesRepId::fromString($value)->value);
    }

    public function test_a_uuid_in_upper_case_is_normalised_to_lower_case(): void
    {
        self::assertSame(self::UUID_V4, SalesRepId::fromString(strtoupper(self::UUID_V4))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valuesThatAreNotAUuid(): iterable
    {
        yield 'nothing' => [''];
        yield 'a word' => ['representative'];
        yield 'the nil UUID' => ['00000000-0000-0000-0000-000000000000'];
        yield 'the max UUID' => ['ffffffff-ffff-ffff-ffff-ffffffffffff'];
        yield 'version 0' => ['9f1c2b3a-4d5e-0f60-8172-a3b4c5d6e7f8'];
        yield 'version 9' => ['9f1c2b3a-4d5e-9f60-8172-a3b4c5d6e7f8'];
        yield 'version f' => ['9f1c2b3a-4d5e-ff60-8172-a3b4c5d6e7f8'];
        yield 'the NCS variant' => ['9f1c2b3a-4d5e-4f60-7172-a3b4c5d6e7f8'];
        yield 'the Microsoft variant' => ['9f1c2b3a-4d5e-4f60-c172-a3b4c5d6e7f8'];
        yield 'the reserved variant' => ['9f1c2b3a-4d5e-4f60-e172-a3b4c5d6e7f8'];
        yield 'no hyphens' => ['9f1c2b3a4d5e4f608172a3b4c5d6e7f8'];
        yield 'braces around it' => ['{'.self::UUID_V4.'}'];
        yield 'a URN' => ['urn:uuid:'.self::UUID_V4];
        yield 'a digit that is not hexadecimal' => ['9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7fg'];
        yield 'a digit too few' => ['9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7f'];
        yield 'text before it' => ['x'.self::UUID_V4];
        yield 'text after it' => [self::UUID_V4.'x'];
        yield 'a trailing newline' => [self::UUID_V4."\n"];
    }

    #[DataProvider('valuesThatAreNotAUuid')]
    public function test_anything_but_a_uuid_is_rejected(string $value): void
    {
        try {
            SalesRepId::fromString($value);
        } catch (InvalidIdentifier $failure) {
            self::assertSame('invalid-identifier', $failure->failureCode);
            self::assertSame('The identifier is not a UUID.', $failure->getMessage());

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_representatives_are_equal_by_value_whatever_the_case_they_came_in(): void
    {
        $representative = SalesRepId::fromString(self::UUID_V4);

        self::assertTrue($representative->equals(SalesRepId::fromString(strtoupper(self::UUID_V4))));
        self::assertFalse($representative->equals(SalesRepId::fromString('9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7f9')));
    }
}
