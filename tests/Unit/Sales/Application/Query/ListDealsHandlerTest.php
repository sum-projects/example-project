<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Query;

use App\Sales\Application\Query\ListDealsHandler;
use App\Sales\Contracts\Query\ListDeals;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealViewMother;
use App\Tests\Support\Sales\InMemoryDealReadModel;
use PHPUnit\Framework\TestCase;

final class ListDealsHandlerTest extends TestCase
{
    private const string OTHER_CUSTOMER_ID = '0193a1b2-0000-7000-8000-0000000000c2';

    private const string OTHER_OWNER_ID = '0193a1b2-0000-7000-8000-0000000000a2';

    public function test_the_page_the_query_asks_for_is_returned(): void
    {
        $newest = DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d5', 'proposal');
        $won = DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d4', 'won');
        $ofAnotherCustomer = DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d3', 'proposal', customerId: self::OTHER_CUSTOMER_ID);
        $ofAnotherOwner = DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d2', 'proposal', ownerId: self::OTHER_OWNER_ID);
        $oldest = DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d1', 'proposal');
        $handler = new ListDealsHandler(new InMemoryDealReadModel($newest, $won, $ofAnotherCustomer, $ofAnotherOwner, $oldest));

        $list = $handler(new ListDeals(
            stage: 'proposal',
            customerId: DealMother::CUSTOMER_ID,
            ownerId: DealMother::OWNER_ID,
            page: 2,
            perPage: 1,
        ));

        self::assertSame([$oldest], $list->items);
        self::assertSame(2, $list->page);
        self::assertSame(1, $list->perPage);
        self::assertSame(2, $list->total);
    }
}
