<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealAlreadyInNegotiation;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesTestCase;

final class AdvanceDealTest extends SalesTestCase
{
    public function test_advancing_a_deal_in_discovery_moves_it_to_proposal_and_touches_nothing_else(): void
    {
        $id = $this->opened();
        $before = $this->deal($id);
        self::mockTime('2026-11-15T09:00:00Z');

        $this->commands()->dispatch(new AdvanceDeal($id));

        $view = $this->deal($id);
        self::assertSame('proposal', $view->stage);
        self::assertSame('2026-11-15T09:00:00Z', $view->updatedAt);
        self::assertSame($before->createdAt, $view->createdAt);
        self::assertSame($before->title, $view->title);
        self::assertSame($before->valueAmount, $view->valueAmount);
        self::assertNull($view->closedAt);
    }

    public function test_advancing_a_deal_in_proposal_moves_it_to_negotiation(): void
    {
        $id = $this->dealInStage(DealStage::Proposal);

        $this->commands()->dispatch(new AdvanceDeal($id));

        self::assertSame('negotiation', $this->deal($id)->stage);
    }

    public function test_advancing_a_deal_stores_one_request_to_project_it_and_no_integration_event(): void
    {
        $id = $this->opened();
        $this->emptyTheOutbox();

        $this->commands()->dispatch(new AdvanceDeal($id));

        self::assertSame([['name' => DealsIndex::DEAL_PROJECTION_DUE, 'body' => ['dealId' => $id]]], $this->outboxMessages());
    }

    public function test_a_deal_in_negotiation_cannot_be_advanced_and_stays_there(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AdvanceDeal($id)));

        self::assertInstanceOf(DealAlreadyInNegotiation::class, $refusal);
        self::assertSame('deal-already-in-negotiation', $refusal->failureCode);
        self::assertSame('negotiation', $this->deal($id)->stage);
    }

    public function test_a_won_deal_cannot_be_advanced(): void
    {
        $id = $this->dealInStage(DealStage::Won);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AdvanceDeal($id)));

        self::assertInstanceOf(DealAlreadyClosed::class, $refusal);
        self::assertSame('deal-already-closed', $refusal->failureCode);
    }

    public function test_a_deal_nobody_opened_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AdvanceDeal($this->uuid())));

        self::assertInstanceOf(DealNotFound::class, $refusal);
        self::assertSame('deal-not-found', $refusal->failureCode);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new AdvanceDeal('not-an-id')));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('dealId', $refusal->violations[0]->property);
    }
}
