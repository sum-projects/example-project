<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\GetDeal;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Sales\SalesTestCase;

final class GetDealTest extends SalesTestCase
{
    public function test_an_opened_deal_is_answered_with_what_the_conversion_carried(): void
    {
        $id = $this->opened(customerId: LeadMother::CUSTOMER_ID, ownerId: LeadMother::OWNER_ID, leadId: LeadMother::ID);

        self::assertEquals(new DealView(
            id: $id,
            customerId: LeadMother::CUSTOMER_ID,
            leadId: LeadMother::ID,
            title: 'Example Ltd - initial deal',
            valueAmount: 150000,
            valueCurrency: 'EUR',
            stage: 'discovery',
            ownerId: LeadMother::OWNER_ID,
            lossReason: null,
            createdAt: LeadMother::CLOSED_AT,
            updatedAt: LeadMother::CLOSED_AT,
            closedAt: null,
        ), $this->deal($id));
    }

    public function test_a_deal_of_a_lead_without_a_company_is_titled_with_the_name_of_the_person(): void
    {
        $id = $this->opened(companyName: null);

        self::assertSame('Ada Nowak - initial deal', $this->deal($id)->title);
    }

    public function test_a_deal_is_answered_by_its_own_identifier(): void
    {
        $this->opened();
        $wanted = $this->opened(valueAmount: 777);
        $this->opened();

        self::assertSame(777, $this->deal($wanted)->valueAmount);
    }

    public function test_a_deal_nobody_opened_is_not_found(): void
    {
        $this->opened();
        $id = $this->uuid();

        $refusal = $this->refusal(fn () => $this->queries()->ask(new GetDeal($id), DealView::class));

        self::assertInstanceOf(DealNotFound::class, $refusal);
        self::assertSame('deal-not-found', $refusal->failureCode);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        $refusal = $this->refusal(fn () => $this->queries()->ask(new GetDeal('not-an-id'), DealView::class));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('dealId', $refusal->violations[0]->property);
    }
}
