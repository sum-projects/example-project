<?php declare(strict_types=1);

namespace App\Tests\Functional\Leads;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Contracts\Query\LeadList;
use App\Leads\Contracts\Query\ListLeads;
use App\Leads\Domain\LeadStatus;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadsTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ListLeadsTest extends LeadsTestCase
{
    public function test_without_leads_the_list_is_empty_with_its_defaults(): void
    {
        $list = $this->list(new ListLeads());

        self::assertSame([], $list->items);
        self::assertSame(1, $list->page);
        self::assertSame(20, $list->perPage);
        self::assertSame(0, $list->total);
    }

    public function test_the_list_holds_the_leads_from_the_newest_to_the_oldest(): void
    {
        $old = $this->captured(email: 'old@example.com');
        self::mockTime('2026-11-14T11:00:00Z');
        $new = $this->captured(email: 'new@example.com');

        $list = $this->list(new ListLeads());

        self::assertSame([$new, $old], array_map(static fn ($view): string => $view->id, $list->items));
        self::assertSame(2, $list->total);
    }

    public function test_the_list_is_filtered_by_status_owner_and_source(): void
    {
        $contacted = $this->leadInStatus(LeadStatus::Contacted, 'contacted@example.com');
        $this->captured(email: 'new@example.com');
        $other = $this->uuid();
        $this->commands()->dispatch(new CaptureLead($other, 'Grace', 'Hopper', 'other@example.com', null, 'event'));
        $this->commands()->dispatch(new AssignLeadOwner($other, '0193a1b2-0000-7000-8000-0000000000a2'));

        self::assertSame([$contacted], $this->ids(new ListLeads(status: 'contacted')));
        self::assertSame([$other], $this->ids(new ListLeads(ownerId: '0193a1b2-0000-7000-8000-0000000000a2')));
        self::assertSame([$other], $this->ids(new ListLeads(source: 'event')));
        self::assertSame([], $this->ids(new ListLeads(status: 'contacted', source: 'event')));
    }

    public function test_the_pages_split_the_list_and_a_page_past_the_end_is_empty_with_the_total(): void
    {
        foreach (range(1, 3) as $n) {
            self::mockTime(\sprintf('2026-11-14T1%d:00:00Z', $n));
            $this->captured(email: $n.'@example.com');
        }

        self::assertCount(2, $this->list(new ListLeads(perPage: 2))->items);
        self::assertCount(1, $this->list(new ListLeads(page: 2, perPage: 2))->items);
        $past = $this->list(new ListLeads(page: 3, perPage: 2));
        self::assertSame([], $past->items);
        self::assertSame(3, $past->total);
        self::assertSame(3, $past->page);
    }

    /**
     * @return iterable<string, array{ListLeads, string}>
     */
    public static function provideQueriesThatAreRefused(): iterable
    {
        yield 'an unknown status' => [new ListLeads(status: 'won'), 'status'];
        yield 'an unknown source' => [new ListLeads(source: 'newsletter'), 'source'];
        yield 'an owner that is no uuid v7' => [new ListLeads(ownerId: 'someone'), 'ownerId'];
        yield 'page zero' => [new ListLeads(page: 0), 'page'];
        yield 'a page beyond the maximum' => [new ListLeads(page: 1_000_001), 'page'];
        yield 'no leads per page' => [new ListLeads(perPage: 0), 'perPage'];
        yield 'more than 100 leads per page' => [new ListLeads(perPage: 101), 'perPage'];
    }

    #[DataProvider('provideQueriesThatAreRefused')]
    public function test_a_filter_or_a_page_out_of_range_is_a_validation_failure(ListLeads $query, string $property): void
    {
        $refusal = $this->refusal(fn () => $this->list($query));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame([$property], array_column(self::violationsOf($refusal), 0));
    }

    public function test_the_greatest_page_and_page_size_are_accepted(): void
    {
        $list = $this->list(new ListLeads(page: 1_000_000, perPage: 100));

        self::assertSame(1_000_000, $list->page);
        self::assertSame(100, $list->perPage);
    }

    private function list(ListLeads $query): LeadList
    {
        return $this->queries()->ask($query, LeadList::class);
    }

    /**
     * @return list<string>
     */
    private function ids(ListLeads $query): array
    {
        return array_map(static fn ($view): string => $view->id, $this->list($query)->items);
    }
}
