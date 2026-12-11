<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Query;

use App\Leads\Application\Query\ListLeadsHandler;
use App\Leads\Contracts\Query\ListLeads;
use App\Tests\Support\Leads\InMemoryLeadReadModel;
use App\Tests\Support\Leads\LeadViewMother;
use PHPUnit\Framework\TestCase;

final class ListLeadsHandlerTest extends TestCase
{
    public function test_the_page_the_query_asks_for_is_returned(): void
    {
        $newest = LeadViewMother::withId('0193a1b2-0000-7000-8000-000000000003');
        $contacted = LeadViewMother::withId('0193a1b2-0000-7000-8000-000000000002', 'contacted');
        $oldest = LeadViewMother::withId('0193a1b2-0000-7000-8000-000000000001');
        $handler = new ListLeadsHandler(new InMemoryLeadReadModel($newest, $contacted, $oldest));

        $list = $handler(new ListLeads(status: 'new', page: 2, perPage: 1));

        self::assertSame([$oldest], $list->items);
        self::assertSame(2, $list->page);
        self::assertSame(1, $list->perPage);
        self::assertSame(2, $list->total);
    }
}
