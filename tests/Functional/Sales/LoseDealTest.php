<?php declare(strict_types=1);

namespace App\Tests\Functional\Sales;

use App\Sales\Contracts\Command\LoseDeal;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealAlreadyClosed;
use App\Sales\Domain\Failure\DealNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Sales\DealsIndex;
use App\Tests\Support\Sales\SalesTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class LoseDealTest extends SalesTestCase
{
    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function provideOpenStages(): iterable
    {
        yield 'discovery' => [DealStage::Discovery];
        yield 'proposal' => [DealStage::Proposal];
        yield 'negotiation' => [DealStage::Negotiation];
    }

    #[DataProvider('provideOpenStages')]
    public function test_a_deal_in_any_open_stage_is_lost_with_the_trimmed_reason_at_that_moment(DealStage $stage): void
    {
        $id = $this->dealInStage($stage);
        self::mockTime('2026-11-20T09:15:00Z');

        $this->commands()->dispatch(new LoseDeal($id, "  The customer chose another supplier.\t"));

        $view = $this->deal($id);
        self::assertSame('lost', $view->stage);
        self::assertSame('The customer chose another supplier.', $view->lossReason);
        self::assertSame('2026-11-20T09:15:00Z', $view->closedAt);
        self::assertSame('2026-11-20T09:15:00Z', $view->updatedAt);
    }

    public function test_losing_a_deal_stores_one_request_to_project_it_and_no_integration_event(): void
    {
        $id = $this->opened();
        $this->emptyTheOutbox();

        $this->commands()->dispatch(new LoseDeal($id, 'No budget.'));

        self::assertSame([['name' => DealsIndex::DEAL_PROJECTION_DUE, 'body' => ['dealId' => $id]]], $this->outboxMessages());
    }

    public function test_a_lost_deal_cannot_be_lost_again_and_keeps_its_first_reason(): void
    {
        $id = $this->opened();
        $this->commands()->dispatch(new LoseDeal($id, 'First reason.'));

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new LoseDeal($id, 'Second reason.')));

        self::assertInstanceOf(DealAlreadyClosed::class, $refusal);
        self::assertSame('deal-already-closed', $refusal->failureCode);
        self::assertSame('First reason.', $this->deal($id)->lossReason);
    }

    public function test_a_won_deal_cannot_be_lost(): void
    {
        $id = $this->dealInStage(DealStage::Won);

        self::assertInstanceOf(DealAlreadyClosed::class, $this->refusal(fn () => $this->commands()->dispatch(new LoseDeal($id, 'Too late.'))));
        self::assertSame('won', $this->deal($id)->stage);
    }

    public function test_a_deal_nobody_opened_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new LoseDeal($this->uuid(), 'No budget.')));

        self::assertInstanceOf(DealNotFound::class, $refusal);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideReasonsThatAreRefused(): iterable
    {
        yield 'nothing' => [''];
        yield 'only spaces' => ['   '];
        yield 'more than 500 characters' => [str_repeat('a', 501)];
        yield 'a control character' => ["No\0 budget"];
    }

    #[DataProvider('provideReasonsThatAreRefused')]
    public function test_a_reason_that_breaks_the_constraints_is_a_validation_failure_and_the_deal_stays_open(string $reason): void
    {
        $id = $this->opened();

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new LoseDeal($id, $reason)));

        self::assertInstanceOf(ValidationFailed::class, $refusal);
        self::assertSame('reason', $refusal->violations[0]->property);
        self::assertSame('discovery', $this->deal($id)->stage);
    }
}
