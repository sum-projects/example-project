<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Command;

use App\Sales\Application\Command\OpenDealFromLead;
use App\Sales\Application\Command\OpenDealFromLeadHandler;
use App\Sales\Domain\DealId;
use App\Sales\Domain\DealStage;
use App\Sales\Domain\Event\DealOpened;
use App\Sales\Domain\Failure\DealValueNotPositive;
use App\Sales\Domain\Failure\InvalidDealTitle;
use App\Shared\Domain\Currency;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Shared\Domain\Failure\UnknownCurrency;
use App\Shared\Domain\Money;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\InMemoryDealRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenDealFromLeadHandlerTest extends TestCase
{
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string LATER = '2026-11-16T09:30:00Z';

    private const string OTHER_ID = '0193a1b2-0000-7000-8000-0000000000d2';

    public function test_the_deal_is_opened_and_saved(): void
    {
        $deals = new InMemoryDealRepository(DealMother::inProposal(self::OTHER_ID));

        self::handle($deals, self::opening(companyName: ' Example Ltd ', valueAmount: 250000, valueCurrency: 'PLN'));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertSame(DealMother::ID, $deal->id->value);
        self::assertSame(DealMother::CUSTOMER_ID, $deal->customerId->value);
        self::assertSame(DealMother::LEAD_ID, $deal->leadId->value);
        self::assertSame('Example Ltd - initial deal', $deal->title->value);
        self::assertEquals(new Money(250000, Currency::PLN), $deal->value);
        self::assertSame(DealMother::OWNER_ID, $deal->ownerId->value);
        self::assertSame(DealStage::Discovery, $deal->stage);
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->createdAt);
        $events = $deal->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(DealOpened::class, $events[0]);
        self::assertEquals(DealMother::inProposal(self::OTHER_ID), $deals->get(DealId::fromString(self::OTHER_ID)));
    }

    public function test_a_lead_without_a_company_opens_a_deal_named_after_the_person(): void
    {
        $deals = new InMemoryDealRepository();

        self::handle($deals, self::opening(companyName: null));

        self::assertSame('Ada Nowak - initial deal', $deals->get(DealId::fromString(DealMother::ID))->title->value);
    }

    public function test_identifiers_are_read_in_upper_case_too(): void
    {
        $deals = new InMemoryDealRepository();

        self::handle($deals, self::opening(dealId: strtoupper(DealMother::ID), ownerId: strtoupper(DealMother::OWNER_ID)));

        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertSame(DealMother::OWNER_ID, $deal->ownerId->value);
    }

    public function test_the_same_opening_twice_opens_one_deal_once(): void
    {
        $deals = new InMemoryDealRepository();

        self::handle($deals, self::opening());
        self::handle($deals, self::opening(), self::LATER);

        self::assertCount(1, $deals->all());
        $deal = $deals->get(DealId::fromString(DealMother::ID));
        self::assertEquals(new DateTimeImmutable(self::NOW), $deal->createdAt);
        self::assertCount(1, $deal->releaseEvents());
    }

    /**
     * @return iterable<string, array{DealStage}>
     */
    public static function stagesReachedInTheMeantime(): iterable
    {
        foreach (DealStage::cases() as $stage) {
            yield $stage->value => [$stage];
        }
    }

    #[DataProvider('stagesReachedInTheMeantime')]
    public function test_a_repeated_opening_leaves_the_deal_as_it_is(DealStage $stage): void
    {
        $deal = DealMother::inStage($stage);
        $deals = new InMemoryDealRepository($deal);

        self::handle($deals, self::opening());

        self::assertEquals([$deal], $deals->all());
    }

    public function test_a_repeated_opening_never_changes_the_deal_it_found(): void
    {
        $deal = DealMother::inDiscovery();
        $deals = new InMemoryDealRepository($deal);

        self::handle($deals, self::opening(
            customerId: '0193a1b2-0000-7000-8000-0000000000c2',
            companyName: null,
            firstName: 'Eva',
            lastName: 'Kowalska',
            ownerId: '0193a1b2-0000-7000-8000-0000000000a2',
            valueAmount: 1,
            valueCurrency: 'PLN',
        ));

        self::assertEquals([$deal], $deals->all());
    }

    /**
     * @return iterable<string, array{OpenDealFromLead, class-string<Failure>}>
     */
    public static function refusedOpenings(): iterable
    {
        yield 'a deal identifier that is not a UUID v7' => [self::opening(dealId: 'deal'), InvalidIdentifier::class];
        yield 'a customer identifier that is not a UUID v7' => [self::opening(customerId: 'customer'), InvalidIdentifier::class];
        yield 'a lead identifier that is not a UUID v7' => [self::opening(leadId: 'lead'), InvalidIdentifier::class];
        yield 'an owner identifier that is not a UUID' => [self::opening(ownerId: 'owner'), InvalidIdentifier::class];
        yield 'an empty company' => [self::opening(companyName: ' '), InvalidDealTitle::class];
        yield 'an empty first name' => [self::opening(companyName: null, firstName: ''), InvalidDealTitle::class];
        yield 'an empty last name' => [self::opening(companyName: null, lastName: "\t"), InvalidDealTitle::class];
        yield 'a currency nobody pays with' => [self::opening(valueCurrency: 'XXX'), UnknownCurrency::class];
        yield 'a value of zero' => [self::opening(valueAmount: 0), DealValueNotPositive::class];
        yield 'a value below zero' => [self::opening(valueAmount: -1), DealValueNotPositive::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedOpenings')]
    public function test_a_value_the_rules_of_sales_refuse_saves_nothing(OpenDealFromLead $command, string $type): void
    {
        $deals = new InMemoryDealRepository();

        try {
            self::handle($deals, $command);
        } catch (Failure $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertSame([], $deals->all());

            return;
        }

        self::fail('The deal was opened.');
    }

    private static function opening(
        string $dealId = DealMother::ID,
        string $customerId = DealMother::CUSTOMER_ID,
        string $leadId = DealMother::LEAD_ID,
        ?string $companyName = 'Example Ltd',
        string $firstName = 'Ada',
        string $lastName = 'Nowak',
        string $ownerId = DealMother::OWNER_ID,
        int $valueAmount = DealMother::VALUE_AMOUNT,
        string $valueCurrency = 'EUR',
    ): OpenDealFromLead {
        return new OpenDealFromLead($dealId, $customerId, $leadId, $companyName, $firstName, $lastName, $ownerId, $valueAmount, $valueCurrency);
    }

    private static function handle(InMemoryDealRepository $deals, OpenDealFromLead $command, string $now = self::NOW): void
    {
        new OpenDealFromLeadHandler($deals, new FixedClock($now))($command);
    }
}
