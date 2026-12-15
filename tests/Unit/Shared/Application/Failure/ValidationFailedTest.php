<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Failure;

use App\Shared\Application\Failure\ValidationFailed;
use App\Shared\Application\Failure\Violation;
use App\Shared\Domain\Failure\InvalidValue;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ValidationFailedTest extends TestCase
{
    public function test_a_validation_failure_is_an_invalid_value(): void
    {
        self::assertTrue(new ReflectionClass(ValidationFailed::class)->isSubclassOf(InvalidValue::class));
    }

    public function test_a_validation_failure_carries_the_validation_failed_code(): void
    {
        $failure = ValidationFailed::withViolations([new Violation('email', 'This value is not a valid email address.')]);

        self::assertSame('validation-failed', $failure->failureCode);
        self::assertSame(ValidationFailed::CODE, $failure->failureCode);
    }

    public function test_a_validation_failure_keeps_its_violations_in_order(): void
    {
        $email = new Violation('email', 'This value is not a valid email address.');
        $name = new Violation('lastName', 'This value should not be blank.');

        $failure = ValidationFailed::withViolations([$email, $name]);

        self::assertSame([$email, $name], $failure->violations);
        self::assertSame('email', $failure->violations[0]->property);
        self::assertSame('This value is not a valid email address.', $failure->violations[0]->message);
    }

    public function test_a_validation_failure_needs_at_least_one_violation(): void
    {
        $this->expectException(LogicException::class);

        ValidationFailed::withViolations([]);
    }
}
