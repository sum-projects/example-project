<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Application\Query;

use App\Customers\Application\Query\ListCustomersHandler;
use App\Customers\Contracts\Query\ListCustomers;
use App\Tests\Support\Customers\CustomerViewMother;
use App\Tests\Support\Customers\InMemoryCustomerReadModel;
use PHPUnit\Framework\TestCase;

final class ListCustomersHandlerTest extends TestCase
{
    public function test_the_page_the_query_asks_for_is_returned(): void
    {
        $newest = CustomerViewMother::withId('0193a1b2-0000-7000-8000-0000000000c3');
        $archived = CustomerViewMother::withId('0193a1b2-0000-7000-8000-0000000000c2', 'archived');
        $oldest = CustomerViewMother::withId('0193a1b2-0000-7000-8000-0000000000c1');
        $handler = new ListCustomersHandler(new InMemoryCustomerReadModel($newest, $archived, $oldest));

        $list = $handler(new ListCustomers(status: 'active', page: 2, perPage: 1));

        self::assertSame([$oldest], $list->items);
        self::assertSame(2, $list->page);
        self::assertSame(1, $list->perPage);
        self::assertSame(2, $list->total);
    }
}
