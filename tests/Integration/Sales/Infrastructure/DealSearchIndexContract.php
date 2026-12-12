<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Application\Projection\DealDocument;
use App\Sales\Application\Projection\DealSearchIndex;
use App\Tests\Support\Sales\DealDocumentMother;
use App\Tests\Support\Sales\InMemoryDealDocuments;

trait DealSearchIndexContract
{
    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    abstract protected function index(): DealSearchIndex;

    abstract protected function held(string $dealId): ?DealDocument;

    public function test_a_document_that_was_put_is_held_as_it_was_with_every_field(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        self::assertEquals(DealDocumentMother::inDiscovery(), $this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_a_closed_deal_is_held_with_its_reason_and_the_moment_it_closed(): void
    {
        $this->index()->put(DealDocumentMother::lost());

        self::assertEquals(DealDocumentMother::lost(), $this->held(DealDocumentMother::lost()->id));
    }

    public function test_a_deal_nobody_put_is_not_held(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        self::assertNull($this->held(self::OTHER_ID));
    }

    public function test_a_document_of_a_higher_version_replaces_the_one_held(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        $this->index()->put(DealDocumentMother::inProposal());

        self::assertEquals(DealDocumentMother::inProposal(), $this->held(DealDocumentMother::inProposal()->id));
    }

    public function test_a_document_of_a_lower_version_does_not_replace_the_one_held_and_is_no_failure(): void
    {
        $this->index()->put(DealDocumentMother::inProposal());

        $this->index()->put(DealDocumentMother::inDiscovery());

        self::assertEquals(DealDocumentMother::inProposal(), $this->held(DealDocumentMother::inProposal()->id));
    }

    public function test_a_document_of_the_same_version_put_again_is_a_success_and_changes_nothing(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        $this->index()->put(DealDocumentMother::inDiscovery());

        self::assertEquals(DealDocumentMother::inDiscovery(), $this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_another_document_of_the_same_version_does_not_replace_the_one_held(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        $this->index()->put(DealDocumentMother::inDiscovery(title: 'Another title'));

        self::assertSame(DealDocumentMother::inDiscovery()->title, $this->held(DealDocumentMother::inDiscovery()->id)?->title);
    }

    public function test_documents_of_different_deals_are_held_side_by_side(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());
        $this->index()->put(DealDocumentMother::inProposal(self::OTHER_ID));

        self::assertSame('discovery', $this->held(DealDocumentMother::inDiscovery()->id)?->stage);
        self::assertSame('proposal', $this->held(self::OTHER_ID)?->stage);
    }

    public function test_a_rebuild_holds_exactly_the_documents_of_the_source_and_counts_them(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery('0193a1b2-0000-7000-8000-0000000000d9'));

        $count = $this->index()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inDiscovery(), DealDocumentMother::inProposal(self::OTHER_ID)), false);

        self::assertSame(2, $count);
        self::assertSame('discovery', $this->held(DealDocumentMother::inDiscovery()->id)?->stage);
        self::assertSame('proposal', $this->held(self::OTHER_ID)?->stage);
        self::assertNull($this->held('0193a1b2-0000-7000-8000-0000000000d9'), 'A deal the source no longer has is not in the rebuilt index.');
    }

    public function test_a_rebuild_of_an_empty_source_leaves_an_empty_index(): void
    {
        $this->index()->put(DealDocumentMother::inDiscovery());

        $count = $this->index()->rebuild(new InMemoryDealDocuments(), false);

        self::assertSame(0, $count);
        self::assertNull($this->held(DealDocumentMother::inDiscovery()->id));
    }

    public function test_a_document_of_a_lower_version_does_not_replace_one_that_a_rebuild_brought_in(): void
    {
        $this->index()->rebuild(new InMemoryDealDocuments(DealDocumentMother::inProposal()), false);

        $this->index()->put(DealDocumentMother::inDiscovery());

        self::assertSame('proposal', $this->held(DealDocumentMother::inDiscovery()->id)?->stage);
    }
}
