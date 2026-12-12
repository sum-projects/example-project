<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Application\Query;

use App\Customers\Application\Query\GetCustomerHandler;
use App\Customers\Contracts\Query\GetCustomer;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Tests\Support\Customers\CustomerMother;
use App\Tests\Support\Customers\CustomerViewMother;
use App\Tests\Support\Customers\InMemoryCustomerReadModel;
use PHPUnit\Framework\TestCase;

final class GetCustomerHandlerTest extends TestCase
{
    public function test_the_view_of_the_customer_is_returned(): void
    {
        $view = CustomerViewMother::withId(CustomerMother::ID);
        $handler = new GetCustomerHandler(new InMemoryCustomerReadModel(
            CustomerViewMother::withId('0193a1b2-0000-7000-8000-0000000000c2'),
            $view,
        ));

        self::assertSame($view, $handler(new GetCustomer(CustomerMother::ID)));
    }

    public function test_an_identifier_is_read_in_upper_case_too(): void
    {
        $view = CustomerViewMother::withId(CustomerMother::ID);
        $handler = new GetCustomerHandler(new InMemoryCustomerReadModel($view));

        self::assertSame($view, $handler(new GetCustomer(strtoupper(CustomerMother::ID))));
    }

    public function test_an_unknown_customer_is_not_found(): void
    {
        try {
            new GetCustomerHandler(new InMemoryCustomerReadModel())(new GetCustomer(CustomerMother::ID));
        } catch (CustomerNotFound $failure) {
            self::assertSame('customer-not-found', $failure->failureCode);
            self::assertSame(
                'No customer has the identifier "0193a1b2-0000-7000-8000-0000000000c1".',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('A customer was found.');
    }
}
