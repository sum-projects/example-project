<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Domain\Deal;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealRepository;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Failure\DealNotFound;
use App\Sales\Domain\LossReason;
use App\Shared\Domain\Currency;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealBuilder;
use App\Tests\Support\Sales\DealMother;
use PHPUnit\Framework\Attributes\DataProvider;

trait DealRepositoryContract
{
    private const string UNKNOWN_ID = '0193a1b2-0000-7000-8000-0000000000ff';

    abstract protected function repository(): DealRepository;

    abstract protected function store(Deal $deal): void;

    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function provideStages(): iterable
    {
        foreach (DealStage::cases() as $stage) {
            yield $stage->value => [$stage];
        }
    }

    #[DataProvider('provideStages')]
    public function test_a_deal_in_every_stage_comes_back_as_it_was_stored(DealStage $stage): void
    {
        $deal = DealMother::inStage($stage);
        $this->store($deal);

        self::assertSameDeal($deal, $this->repository()->get($deal->id));
    }

    public function test_a_lost_deal_comes_back_with_its_reason_and_the_moment_it_closed(): void
    {
        $this->store(DealMother::lost());

        $found = $this->repository()->get(DealId::fromString(DealMother::ID));

        self::assertSame(DealMother::LOSS_REASON, $found->lossReason?->value);
        self::assertSame(DealMother::CLOSED_AT, $found->closedAt?->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_a_loss_reason_with_line_breaks_and_letters_outside_ascii_comes_back_whole(): void
    {
        $deal = DealMother::inProposal();
        $deal->lose(new LossReason("Wybrali innego dostawcę.\nCena była zbyt wysoka."), new FixedClock(DealMother::CLOSED_AT));
        $this->store($deal);

        self::assertSame("Wybrali innego dostawcę.\nCena była zbyt wysoka.", $this->repository()->get($deal->id)->lossReason?->value);
    }

    public function test_an_open_deal_comes_back_without_a_reason_and_without_a_closing_moment(): void
    {
        $this->store(DealMother::inNegotiation());

        $found = $this->repository()->get(DealId::fromString(DealMother::ID));

        self::assertNull($found->lossReason);
        self::assertNull($found->closedAt);
    }

    public function test_a_won_deal_comes_back_without_a_reason_and_with_the_moment_it_closed(): void
    {
        $this->store(DealMother::won());

        $found = $this->repository()->get(DealId::fromString(DealMother::ID));

        self::assertNull($found->lossReason);
        self::assertSame(DealMother::CLOSED_AT, $found->closedAt?->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_the_money_comes_back_with_its_amount_and_its_currency(): void
    {
        $this->store(DealBuilder::aDeal()->withValue(9_876_543_210, Currency::PLN)->build());

        $found = $this->repository()->get(DealId::fromString(DealMother::ID));

        self::assertSame(9_876_543_210, $found->value->amount);
        self::assertSame(Currency::PLN, $found->value->currency);
    }

    public function test_the_identifiers_and_the_title_come_back_as_they_were_stored(): void
    {
        $this->store(DealBuilder::aDeal()
            ->withCustomerId('0193a1b2-0000-7000-8000-0000000000c9')
            ->withLeadId('0193a1b2-0000-7000-8000-000000000009')
            ->withOwnerId('0193a1b2-0000-7000-8000-0000000000a9')
            ->withTitle(' Zoë Łukasiewicz - initial deal ')
            ->build());

        $found = $this->repository()->get(DealId::fromString(DealMother::ID));

        self::assertSame('0193a1b2-0000-7000-8000-0000000000c9', $found->customerId->value);
        self::assertSame('0193a1b2-0000-7000-8000-000000000009', $found->leadId->value);
        self::assertSame('0193a1b2-0000-7000-8000-0000000000a9', $found->ownerId->value);
        self::assertSame('Zoë Łukasiewicz - initial deal', $found->title->value);
    }

    public function test_a_deal_that_was_stored_again_after_advancing_is_in_the_next_stage(): void
    {
        $this->store(DealMother::inDiscovery());
        $loaded = $this->repository()->get(DealId::fromString(DealMother::ID));
        $loaded->advance(new FixedClock(DealMother::PROPOSAL_AT));
        $this->store($loaded);

        $found = $this->repository()->get($loaded->id);

        self::assertSame(DealStage::Proposal, $found->stage);
        self::assertSame(DealMother::PROPOSAL_AT, $found->updatedAt->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_a_stored_deal_exists(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertTrue($this->repository()->exists(DealId::fromString(DealMother::ID)));
    }

    public function test_a_deal_nobody_stored_does_not_exist(): void
    {
        $this->store(DealMother::inDiscovery());

        self::assertFalse($this->repository()->exists(DealId::fromString(self::UNKNOWN_ID)));
    }

    public function test_a_deal_nobody_stored_is_not_found(): void
    {
        try {
            $this->repository()->get(DealId::fromString(self::UNKNOWN_ID));
            self::fail('A deal nobody stored should not be found.');
        } catch (DealNotFound $failure) {
            self::assertSame('deal-not-found', $failure->failureCode);
        }
    }

    public function test_a_deal_is_found_by_its_identifier_and_no_other(): void
    {
        $this->store(DealBuilder::aDeal()->withId('0193a1b2-0000-7000-8000-0000000000d1')->withTitle('One - initial deal')->build());
        $this->store(DealBuilder::aDeal()->withId('0193a1b2-0000-7000-8000-0000000000d2')->withTitle('Two - initial deal')->build());

        self::assertSame('Two - initial deal', $this->repository()->get(DealId::fromString('0193a1b2-0000-7000-8000-0000000000d2'))->title->value);
    }

    protected static function assertSameDeal(Deal $expected, Deal $actual): void
    {
        self::assertTrue($expected->id->equals($actual->id));
        self::assertTrue($expected->customerId->equals($actual->customerId));
        self::assertTrue($expected->leadId->equals($actual->leadId));
        self::assertTrue($expected->title->equals($actual->title));
        self::assertTrue($expected->value->equals($actual->value));
        self::assertTrue($expected->ownerId->equals($actual->ownerId));
        self::assertSame($expected->stage, $actual->stage);
        self::assertSame($expected->lossReason?->value, $actual->lossReason?->value);
        self::assertSame($expected->createdAt->getTimestamp(), $actual->createdAt->getTimestamp());
        self::assertSame($expected->updatedAt->getTimestamp(), $actual->updatedAt->getTimestamp());
        self::assertSame($expected->closedAt?->getTimestamp(), $actual->closedAt?->getTimestamp());
    }
}
