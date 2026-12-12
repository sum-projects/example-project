<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\WinDeal;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\Failure\DealNotInNegotiation;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesTestCase;

final class WinDealTest extends SalesTestCase
{
    public function test_winning_a_deal_in_negotiation_closes_it_as_won_at_that_moment(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);
        self::mockTime('2026-11-20T09:15:00Z');

        $this->commands()->dispatch(new WinDeal($id));

        $view = $this->deal($id);
        self::assertSame('won', $view->stage);
        self::assertSame('2026-11-20T09:15:00Z', $view->closedAt);
        self::assertSame('2026-11-20T09:15:00Z', $view->updatedAt);
        self::assertNull($view->lossReason);
    }

    public function test_winning_a_deal_stores_one_request_to_project_it_and_no_integration_event(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);
        $this->emptyTheOutbox();

        $this->commands()->dispatch(new WinDeal($id));

        self::assertSame([['name' => DealsIndex::DEAL_PROJECTION_DUE, 'body' => ['dealId' => $id]]], $this->outboxMessages());
    }

    public function test_a_deal_in_discovery_cannot_be_won_and_stays_open(): void
    {
        $id = $this->opened();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new WinDeal($id)));

        self::assertInstanceOf(DealNotInNegotiation::class, $refusal);
        self::assertSame('deal-not-in-negotiation', $refusal->failureCode);
        self::assertSame('discovery', $this->deal($id)->stage);
    }

    public function test_a_deal_in_proposal_cannot_be_won(): void
    {
        $id = $this->dealInStage(DealStage::Proposal);

        self::assertInstanceOf(DealNotInNegotiation::class, $this->refusal(fn () => $this->commands()->dispatch(new WinDeal($id))));
    }

    public function test_a_won_deal_cannot_be_won_again_and_is_left_as_it_was(): void
    {
        $id = $this->dealInStage(DealStage::Won);
        $before = $this->deal($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new WinDeal($id)));

        self::assertInstanceOf(DealAlreadyClosed::class, $refusal);
        self::assertSame('deal-already-closed', $refusal->failureCode);
        self::assertEquals($before, $this->deal($id));
    }

    public function test_a_lost_deal_cannot_be_won(): void
    {
        $id = $this->dealInStage(DealStage::Lost);

        self::assertInstanceOf(DealAlreadyClosed::class, $this->refusal(fn () => $this->commands()->dispatch(new WinDeal($id))));
    }

    public function test_a_deal_nobody_opened_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new WinDeal($this->uuid())));

        self::assertInstanceOf(DealNotFound::class, $refusal);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        self::assertInstanceOf(ValidationFailed::class, $this->refusal(fn () => $this->commands()->dispatch(new WinDeal('not-an-id'))));
    }
}
