<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Application\Command\OpenDealFromLead;
use App\Sales\Domain\Failure\DealAlreadyOpened;
use App\Tests\Support\Leads\LeadConvertedMother;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Sales\BlindableDealRepository;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesTestCase;

final class OpenDealOnLeadConvertedTest extends SalesTestCase
{
    public function test_a_lead_converted_event_received_from_the_sales_queue_opens_the_deal_in_discovery(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());

        $view = $this->deal(LeadMother::DEAL_ID);
        self::assertSame(LeadMother::DEAL_ID, $view->id);
        self::assertSame(LeadMother::CUSTOMER_ID, $view->customerId);
        self::assertSame(LeadMother::ID, $view->leadId);
        self::assertSame('Example Ltd - initial deal', $view->title);
        self::assertSame(150000, $view->valueAmount);
        self::assertSame('EUR', $view->valueCurrency);
        self::assertSame(LeadMother::OWNER_ID, $view->ownerId);
        self::assertSame('discovery', $view->stage);
        self::assertNull($view->lossReason);
        self::assertNull($view->closedAt);
        self::assertSame(LeadMother::CLOSED_AT, $view->createdAt);
        self::assertSame(LeadMother::CLOSED_AT, $view->updatedAt);
    }

    public function test_the_value_and_the_owner_of_the_event_are_the_value_and_the_owner_of_the_deal(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event(ownerId: '0193a1b2-0000-7000-8000-0000000000a7', estimatedValueAmount: 4200, estimatedValueCurrency: 'PLN'));

        $view = $this->deal(LeadMother::DEAL_ID);
        self::assertSame(4200, $view->valueAmount);
        self::assertSame('PLN', $view->valueCurrency);
        self::assertSame('0193a1b2-0000-7000-8000-0000000000a7', $view->ownerId);
    }

    public function test_a_lead_without_a_company_opens_a_deal_titled_with_the_name_of_the_person(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event(companyName: null));

        self::assertSame('Ada Nowak - initial deal', $this->deal(LeadMother::DEAL_ID)->title);
    }

    public function test_the_same_event_received_twice_leaves_one_deal(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());

        self::assertSame(1, $this->dealCount());
    }

    public function test_an_event_received_again_does_not_undo_what_happened_to_the_deal_since(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());
        $this->connection()->executeStatement("UPDATE sales.deal SET stage = 'proposal'");

        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());

        self::assertSame('proposal', $this->deal(LeadMother::DEAL_ID)->stage);
    }

    public function test_events_of_different_conversions_open_different_deals(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event(dealId: '0193a1b2-0000-7000-8000-0000000000d2'));

        self::assertSame(2, $this->dealCount());
    }

    public function test_opening_a_deal_stores_one_request_to_project_it_and_no_integration_event(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());

        self::assertSame([['name' => DealsIndex::DEAL_PROJECTION_DUE, 'body' => ['dealId' => LeadMother::DEAL_ID]]], $this->outboxMessages());
    }

    public function test_an_event_received_again_stores_no_second_request_to_project_the_deal(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());

        self::assertCount(1, $this->outboxMessages());
    }

    public function test_a_duplicate_opening_that_slips_past_the_existence_check_is_a_deal_already_opened_failure(): void
    {
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event());
        $this->repository()->blind();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new OpenDealFromLead(
            LeadMother::DEAL_ID,
            LeadMother::CUSTOMER_ID,
            LeadMother::ID,
            'Example Ltd',
            'Ada',
            'Nowak',
            LeadMother::OWNER_ID,
            150000,
            'EUR',
        )));

        self::assertInstanceOf(DealAlreadyOpened::class, $refusal);
        self::assertSame('deal-already-opened', $refusal->failureCode);
        self::assertSame(1, $this->dealCount());
    }

    private function repository(): BlindableDealRepository
    {
        $repository = $this->service(BlindableDealRepository::class);
        self::assertInstanceOf(BlindableDealRepository::class, $repository);

        return $repository;
    }
}
