<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\EventHandler;

use App\Sales\Application\EventHandler\ProjectDeal;
use App\Sales\Application\Projection\DealProjectionDue;
use App\Tests\Support\Sales\DealDocumentMother;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealDocuments;
use App\Tests\Support\Sales\InMemoryDealSearchIndex;
use PHPUnit\Framework\TestCase;

final class ProjectDealTest extends TestCase
{
    private const string OTHER_DEAL_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_current_state_of_the_deal_is_put_into_the_index(): void
    {
        $currentState = DealDocumentMother::inProposal();
        $index = new InMemoryDealSearchIndex(DealDocumentMother::inDiscovery());

        new ProjectDeal(new InMemoryDealDocuments($currentState), $index)(new DealProjectionDue(DealMother::ID));

        self::assertSame([$currentState], $index->all());
    }

    public function test_only_the_deal_the_message_names_is_put_into_the_index(): void
    {
        $index = new InMemoryDealSearchIndex();
        $documents = new InMemoryDealDocuments(DealDocumentMother::inDiscovery(), DealDocumentMother::inDiscovery(self::OTHER_DEAL_ID));

        new ProjectDeal($documents, $index)(new DealProjectionDue(self::OTHER_DEAL_ID));

        self::assertEquals([DealDocumentMother::inDiscovery(self::OTHER_DEAL_ID)], $index->all());
    }

    public function test_a_message_for_a_deal_that_does_not_exist_puts_nothing(): void
    {
        $index = new InMemoryDealSearchIndex();

        new ProjectDeal(new InMemoryDealDocuments(DealDocumentMother::inDiscovery()), $index)(new DealProjectionDue(self::OTHER_DEAL_ID));

        self::assertSame([], $index->all());
    }

    public function test_the_same_message_handled_twice_leaves_the_same_state(): void
    {
        $currentState = DealDocumentMother::inProposal();
        $index = new InMemoryDealSearchIndex();
        $projectDeal = new ProjectDeal(new InMemoryDealDocuments($currentState), $index);

        $projectDeal(new DealProjectionDue(DealMother::ID));
        $projectDeal(new DealProjectionDue(DealMother::ID));

        self::assertSame([$currentState], $index->all());
    }

    public function test_a_message_handled_after_a_later_change_puts_the_state_the_deal_has_now(): void
    {
        $documents = new InMemoryDealDocuments(DealDocumentMother::inDiscovery());
        $index = new InMemoryDealSearchIndex();
        $projectDeal = new ProjectDeal($documents, $index);
        $messageOfTheOpening = new DealProjectionDue(DealMother::ID);
        $stateAfterAdvancing = DealDocumentMother::inProposal();

        $documents->hold($stateAfterAdvancing);
        $projectDeal($messageOfTheOpening);

        self::assertSame([$stateAfterAdvancing], $index->all());
    }
}
