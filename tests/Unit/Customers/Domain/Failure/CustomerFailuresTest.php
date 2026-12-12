<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Domain\Failure;

use App\Customers\Domain\CustomerId;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Customers\Domain\Failure\CustomerAlreadyRegistered;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Customers\Domain\Failure\InvalidCompanyName;
use App\Customers\Domain\Failure\InvalidPersonName;
use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;
use App\Tests\Support\Customers\CustomerMother;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CustomerFailuresTest extends TestCase
{
    /**
     * @return iterable<string, array{Failure, class-string<Failure>}>
     */
    public static function failures(): iterable
    {
        yield 'customer-not-found' => [CustomerNotFound::withId(CustomerId::fromString(CustomerMother::ID)), NotFound::class];
        yield 'customer-already-archived' => [CustomerAlreadyArchived::becauseArchivedBefore(), Conflict::class];
        yield 'customer-already-registered' => [CustomerAlreadyRegistered::byAConcurrentRegistration(), Conflict::class];
        yield 'invalid-person-name' => [InvalidPersonName::becauseMalformed(), InvalidValue::class];
        yield 'invalid-company-name' => [InvalidCompanyName::becauseMalformed(), InvalidValue::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('failures')]
    public function test_a_failure_has_the_type_and_the_code_of_the_domain_model(Failure $failure, string $type): void
    {
        self::assertInstanceOf($type, $failure);
        self::assertSame($this->dataName(), $failure->failureCode);
    }

    public function test_a_customer_registered_at_the_same_time_is_reported_without_personal_data(): void
    {
        self::assertSame(
            'A customer with the identifier was registered at the same time.',
            CustomerAlreadyRegistered::byAConcurrentRegistration()->getMessage(),
        );
    }

    public function test_a_missing_customer_is_reported_by_its_identifier(): void
    {
        self::assertSame(
            'No customer has the identifier "0193a1b2-0000-7000-8000-0000000000c1".',
            CustomerNotFound::withId(CustomerId::fromString(CustomerMother::ID))->getMessage(),
        );
    }
}
