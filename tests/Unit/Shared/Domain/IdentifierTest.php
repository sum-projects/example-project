<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Shared\Domain\Identifier;
use App\Shared\Domain\SalesRepId;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class IdentifierTest extends TestCase
{
    private const string UUID = '0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b';

    public function test_an_identifier_keeps_the_uuid_it_was_built_from(): void
    {
        self::assertSame(self::UUID, SampleId::fromString(self::UUID)->value);
    }

    public function test_an_identifier_is_normalised_to_lower_case(): void
    {
        self::assertSame(self::UUID, SampleId::fromString(strtoupper(self::UUID))->value);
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
        self::assertSame($value, SampleId::fromString($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valuesThatAreNotAUuidV7(): iterable
    {
        yield 'nothing' => [''];
        yield 'a word' => ['lead'];
        yield 'a UUID v1' => ['0193a1b2-c3d4-1e5f-8a6b-7c8d9e0f1a2b'];
        yield 'a UUID v4' => ['0193a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b'];
        yield 'a UUID v6' => ['0193a1b2-c3d4-6e5f-8a6b-7c8d9e0f1a2b'];
        yield 'a UUID v8' => ['0193a1b2-c3d4-8e5f-8a6b-7c8d9e0f1a2b'];
        yield 'another variant' => ['0193a1b2-c3d4-7e5f-ca6b-7c8d9e0f1a2b'];
        yield 'no hyphens' => ['0193a1b2c3d47e5f8a6b7c8d9e0f1a2b'];
        yield 'a digit that is not hexadecimal' => ['0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2g'];
        yield 'text before it' => ['x'.self::UUID];
        yield 'text after it' => [self::UUID.'x'];
        yield 'a trailing newline' => [self::UUID."\n"];
    }

    #[DataProvider('valuesThatAreNotAUuidV7')]
    public function test_anything_but_a_uuid_v7_is_rejected(string $value): void
    {
        try {
            SampleId::fromString($value);
        } catch (InvalidIdentifier $failure) {
            self::assertSame('invalid-identifier', $failure->failureCode);
            self::assertSame('The identifier is not a UUID v7.', $failure->getMessage());

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_a_kind_that_widens_what_it_accepts_leaves_every_other_kind_to_uuid_v7(): void
    {
        $uuidV4 = '0193a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b';

        self::assertSame($uuidV4, SalesRepId::fromString($uuidV4)->value);

        $this->expectExceptionObject(InvalidIdentifier::becauseNotAUuidV7());

        SampleId::fromString($uuidV4);
    }

    public function test_each_kind_names_what_it_expected_when_it_refuses_a_value(): void
    {
        self::assertSame('The identifier is not a UUID v7.', self::refusalOf(static fn () => SampleId::fromString('x'))->getMessage());
        self::assertSame('The identifier is not a UUID.', self::refusalOf(static fn () => SalesRepId::fromString('x'))->getMessage());
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function rulesAKindMayReplace(): iterable
    {
        yield 'what it accepts' => ['accepts'];
        yield 'how it refuses' => ['refusal'];
    }

    #[DataProvider('rulesAKindMayReplace')]
    public function test_a_kind_of_identifier_may_replace_a_rule_it_inherits(string $rule): void
    {
        $method = new ReflectionMethod(Identifier::class, $rule);

        self::assertTrue($method->isProtected());
        self::assertFalse($method->isFinal());
    }

    public function test_an_identifier_converts_to_its_value(): void
    {
        self::assertSame(self::UUID, (string) SampleId::fromString(self::UUID));
    }

    public function test_identifiers_of_one_kind_are_equal_by_value(): void
    {
        $id = SampleId::fromString(self::UUID);

        self::assertTrue($id->equals(SampleId::fromString(self::UUID)));
        self::assertFalse($id->equals(SampleId::fromString('0193a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2c')));
    }

    public function test_identifiers_of_different_kinds_are_never_equal(): void
    {
        $id = SampleId::fromString(self::UUID);
        $other = SalesRepId::fromString(self::UUID);

        self::assertFalse($id->equals($other));
        self::assertFalse($other->equals($id));
    }

    /**
     * @param Closure(): Identifier $build
     */
    private static function refusalOf(Closure $build): InvalidIdentifier
    {
        try {
            $build();
        } catch (InvalidIdentifier $failure) {
            return $failure;
        }

        self::fail('The value was accepted.');
    }
}

final readonly class SampleId extends Identifier
{
}
