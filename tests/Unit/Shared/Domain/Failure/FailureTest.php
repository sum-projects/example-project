<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Failure;

use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FailureTest extends TestCase
{
    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function wellFormedCodes(): iterable
    {
        yield 'a single letter' => ['a'];
        yield 'words joined by hyphens' => ['lead-not-qualified'];
        yield 'words with digits' => ['v2-thing'];
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function malformedCodes(): iterable
    {
        yield 'upper case' => ['Lead-not-qualified'];
        yield 'an underscore' => ['lead_not_qualified'];
        yield 'a space' => ['lead not-qualified'];
        yield 'a leading hyphen' => ['-lead'];
        yield 'a trailing hyphen' => ['lead-'];
        yield 'a double hyphen' => ['lead--qualified'];
        yield 'a trailing newline' => ["lead\n"];
    }

    /**
     * @param non-empty-string $code
     */
    #[DataProvider('wellFormedCodes')]
    public function test_a_failure_accepts_a_well_formed_code(string $code): void
    {
        self::assertSame($code, TestFailure::because($code)->failureCode);
    }

    /**
     * @param non-empty-string $code
     */
    #[DataProvider('malformedCodes')]
    public function test_a_failure_rejects_a_malformed_code(string $code): void
    {
        $this->expectException(\LogicException::class);

        TestFailure::because($code);
    }

    public function test_a_failure_rejects_an_empty_code(): void
    {
        $this->expectException(\LogicException::class);

        // The declared type forbids an empty code, so only an untyped call can pass one.
        new \ReflectionMethod(TestFailure::class, 'because')->invoke(null, '');
    }

    public function test_a_failure_exposes_its_code_message_and_previous_exception(): void
    {
        $previous = new \RuntimeException('Cause.');

        $failure = TestFailure::because('lead-not-qualified', 'The lead is not qualified.', $previous);

        self::assertSame('lead-not-qualified', $failure->failureCode);
        self::assertSame('The lead is not qualified.', $failure->getMessage());
        self::assertSame($previous, $failure->getPrevious());
        self::assertSame(0, $failure->getCode());
    }

    public function test_a_failure_without_a_previous_exception_has_none(): void
    {
        self::assertNull(TestFailure::because('a')->getPrevious());
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function categories(): iterable
    {
        yield 'not found' => [NotFound::class];
        yield 'conflict' => [Conflict::class];
        yield 'invalid value' => [InvalidValue::class];
    }

    /**
     * @param class-string $category
     */
    #[DataProvider('categories')]
    public function test_every_category_is_a_failure(string $category): void
    {
        self::assertSame(Failure::class, get_parent_class($category));
    }
}

/**
 * @internal
 */
final class TestFailure extends Failure
{
    /**
     * @param non-empty-string $code
     */
    public static function because(string $code, string $message = 'Something failed.', ?\Throwable $previous = null): self
    {
        return new self($code, $message, $previous);
    }
}
