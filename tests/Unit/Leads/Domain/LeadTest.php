<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Domain;

use App\Leads\Domain\CompanyName;
use App\Leads\Domain\CustomerId;
use App\Leads\Domain\DealId;
use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\Event\LeadCaptured;
use App\Leads\Domain\Event\LeadContacted;
use App\Leads\Domain\Event\LeadConverted;
use App\Leads\Domain\Event\LeadDisqualified;
use App\Leads\Domain\Event\LeadOwnerAssigned;
use App\Leads\Domain\Event\LeadQualified;
use App\Leads\Domain\Failure\EstimatedValueNotPositive;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Leads\Domain\Failure\LeadHasNoOwner;
use App\Leads\Domain\Failure\LeadNotContacted;
use App\Leads\Domain\Failure\LeadNotNew;
use App\Leads\Domain\Failure\LeadNotQualified;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\Currency;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Email;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Money;
use App\Shared\Domain\SalesRepId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Leads\InMemoryLeadRepository;
use App\Tests\Support\Leads\InMemoryUniqueLeadEmailSpecification;
use App\Tests\Support\Leads\LeadMother;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LeadTest extends TestCase
{
    /** Later than any step of the object mother. */
    private const string NOW = '2026-11-15T09:30:00Z';

    private const string OTHER_OWNER_ID = '0193a1b2-0000-7000-8000-0000000000a2';

    public function test_a_captured_lead_is_new_and_nobody_owns_it(): void
    {
        $id = LeadId::fromString(LeadMother::ID);
        $name = new PersonName('Ada', 'Nowak');
        $email = new Email('ada@example.com');
        $companyName = new CompanyName('Example Ltd');

        $lead = Lead::capture($id, $name, $email, $companyName, LeadSource::Referral, self::uniqueAmong(), self::clock());

        self::assertSame($id, $lead->id);
        self::assertSame($name, $lead->name);
        self::assertSame($email, $lead->email);
        self::assertSame($companyName, $lead->companyName);
        self::assertSame(LeadSource::Referral, $lead->source);
        self::assertSame(LeadStatus::New, $lead->status);
        self::assertNull($lead->ownerId);
        self::assertNull($lead->estimatedValue);
        self::assertNull($lead->disqualificationReason);
        self::assertEquals(self::now(), $lead->createdAt);
        self::assertEquals(self::now(), $lead->updatedAt);
        self::assertSame(1, $lead->version);
        self::assertEquals(
            [new LeadCaptured($id, $name, $email, $companyName, LeadSource::Referral, self::now())],
            $lead->releaseEvents(),
        );
    }

    public function test_a_lead_can_be_captured_without_a_company(): void
    {
        $lead = self::capture(self::uniqueAmong());

        self::assertNull($lead->companyName);
        $event = self::onlyEvent($lead);
        self::assertInstanceOf(LeadCaptured::class, $event);
        self::assertNull($event->companyName);
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function openStatuses(): iterable
    {
        yield 'new' => [LeadStatus::New];
        yield 'contacted' => [LeadStatus::Contacted];
        yield 'qualified' => [LeadStatus::Qualified];
    }

    #[DataProvider('openStatuses')]
    public function test_the_email_of_a_lead_that_is_not_closed_cannot_be_captured_again(LeadStatus $status): void
    {
        $failure = self::failureOf(static fn (): Lead => self::capture(self::uniqueAmong(LeadMother::inStatus($status))));

        self::assertInstanceOf(LeadEmailAlreadyTaken::class, $failure);
        self::assertSame('lead-email-already-taken', $failure->failureCode);
        self::assertSame('Another lead that is not closed has the same email address.', $failure->getMessage());
    }

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function terminalStatuses(): iterable
    {
        yield 'converted' => [LeadStatus::Converted];
        yield 'disqualified' => [LeadStatus::Disqualified];
    }

    #[DataProvider('terminalStatuses')]
    public function test_the_email_of_a_closed_lead_can_be_captured_again(LeadStatus $status): void
    {
        $lead = self::capture(self::uniqueAmong(LeadMother::inStatus($status)));

        self::assertSame(LeadMother::EMAIL, $lead->email->value);
        self::assertInstanceOf(LeadCaptured::class, self::onlyEvent($lead));
    }

    #[DataProvider('openStatuses')]
    public function test_an_owner_can_be_assigned_until_the_lead_is_closed(LeadStatus $status): void
    {
        $lead = LeadMother::inStatus($status);
        $ownerId = SalesRepId::fromString(self::OTHER_OWNER_ID);

        $lead->assignOwner($ownerId, self::clock());

        self::assertSame($ownerId, $lead->ownerId);
        self::assertSame($status, $lead->status);
        self::assertChangedNow($lead);
        self::assertEquals([new LeadOwnerAssigned($lead->id, $ownerId, self::now())], $lead->releaseEvents());
    }

    public function test_assigning_the_current_owner_again_changes_nothing(): void
    {
        $lead = LeadMother::newWithOwner();

        $lead->assignOwner(SalesRepId::fromString(LeadMother::OWNER_ID), self::clock());

        self::assertSame(LeadMother::OWNER_ID, $lead->ownerId?->value);
        self::assertEquals(new \DateTimeImmutable(LeadMother::ASSIGNED_AT), $lead->updatedAt);
        self::assertSame([], $lead->releaseEvents());
    }

    public function test_a_new_lead_with_an_owner_can_be_marked_contacted(): void
    {
        $lead = LeadMother::newWithOwner();

        $lead->markContacted(self::clock());

        self::assertSame(LeadStatus::Contacted, $lead->status);
        self::assertChangedNow($lead);
        self::assertEquals([new LeadContacted($lead->id, self::now())], $lead->releaseEvents());
    }

    public function test_a_contacted_lead_can_be_qualified_with_the_smallest_positive_value(): void
    {
        $lead = LeadMother::contacted();
        $estimatedValue = new Money(1, Currency::PLN);

        $lead->qualify($estimatedValue, self::clock());

        self::assertSame(LeadStatus::Qualified, $lead->status);
        self::assertSame($estimatedValue, $lead->estimatedValue);
        self::assertChangedNow($lead);
        self::assertEquals([new LeadQualified($lead->id, $estimatedValue, self::now())], $lead->releaseEvents());
    }

    #[DataProvider('openStatuses')]
    public function test_a_lead_can_be_disqualified_until_it_is_closed(LeadStatus $status): void
    {
        $lead = LeadMother::inStatus($status);
        $reason = new DisqualificationReason('Chose a competitor.');

        $lead->disqualify($reason, self::clock());

        self::assertSame(LeadStatus::Disqualified, $lead->status);
        self::assertSame($reason, $lead->disqualificationReason);
        self::assertChangedNow($lead);
        self::assertEquals([new LeadDisqualified($lead->id, $reason, self::now())], $lead->releaseEvents());
    }

    public function test_a_qualified_lead_can_be_converted(): void
    {
        $lead = LeadMother::qualified();
        $customerId = CustomerId::fromString(LeadMother::CUSTOMER_ID);
        $dealId = DealId::fromString(LeadMother::DEAL_ID);

        $lead->convert($customerId, $dealId, self::clock());

        self::assertSame(LeadStatus::Converted, $lead->status);
        self::assertChangedNow($lead);
        self::assertEquals(
            [new LeadConverted(
                LeadId::fromString(LeadMother::ID),
                $customerId,
                $dealId,
                new PersonName('Ada', 'Nowak'),
                new Email('ada@example.com'),
                new CompanyName('Example Ltd'),
                SalesRepId::fromString(LeadMother::OWNER_ID),
                new Money(150000, Currency::EUR),
                self::now(),
            )],
            $lead->releaseEvents(),
        );
    }

    /**
     * Every combination of a status and an operation that the transition table does not allow.
     * The arguments of the operations are valid, so only the status can be the cause.
     *
     * @return iterable<string, array{LeadStatus, \Closure(Lead): void, class-string<Failure>, string, string}>
     */
    public static function refusedTransitions(): iterable
    {
        $operations = self::operations();

        foreach ([LeadStatus::Converted, LeadStatus::Disqualified] as $status) {
            foreach ($operations as $name => $operation) {
                yield \sprintf('%s on a lead that is %s', $name, $status->value) => [
                    $status,
                    $operation,
                    LeadAlreadyClosed::class,
                    'lead-already-closed',
                    \sprintf('A closed lead cannot be changed; the lead is in status "%s".', $status->value),
                ];
            }
        }

        foreach ([LeadStatus::Contacted, LeadStatus::Qualified] as $status) {
            yield \sprintf('markContacted on a lead that is %s', $status->value) => [
                $status,
                $operations['markContacted'],
                LeadNotNew::class,
                'lead-not-new',
                \sprintf('Only a new lead can be marked contacted; the lead is in status "%s".', $status->value),
            ];
        }

        foreach ([LeadStatus::New, LeadStatus::Qualified] as $status) {
            yield \sprintf('qualify on a lead that is %s', $status->value) => [
                $status,
                $operations['qualify'],
                LeadNotContacted::class,
                'lead-not-contacted',
                \sprintf('Only a contacted lead can be qualified; the lead is in status "%s".', $status->value),
            ];
        }

        foreach ([LeadStatus::New, LeadStatus::Contacted] as $status) {
            yield \sprintf('convert on a lead that is %s', $status->value) => [
                $status,
                $operations['convert'],
                LeadNotQualified::class,
                'lead-not-qualified',
                \sprintf('Only a qualified lead can be converted; the lead is in status "%s".', $status->value),
            ];
        }
    }

    /**
     * @param \Closure(Lead): void  $operation
     * @param class-string<Failure> $type
     */
    #[DataProvider('refusedTransitions')]
    public function test_an_operation_the_status_does_not_allow_is_refused(
        LeadStatus $status,
        \Closure $operation,
        string $type,
        string $code,
        string $message,
    ): void {
        $failure = self::assertRefused(LeadMother::inStatus($status), $operation);

        self::assertInstanceOf($type, $failure);
        self::assertSame($code, $failure->failureCode);
        self::assertSame($message, $failure->getMessage());
    }

    public function test_a_lead_without_an_owner_cannot_be_marked_contacted(): void
    {
        $failure = self::assertRefused(LeadMother::new(), self::operations()['markContacted']);

        self::assertInstanceOf(LeadHasNoOwner::class, $failure);
        self::assertSame('lead-has-no-owner', $failure->failureCode);
        self::assertSame('Only a lead with an owner can be marked contacted.', $failure->getMessage());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function amountsThatAreNotPositive(): iterable
    {
        yield 'zero' => [0];
        yield 'less than zero' => [-1];
    }

    #[DataProvider('amountsThatAreNotPositive')]
    public function test_a_lead_cannot_be_qualified_without_a_positive_value(int $amount): void
    {
        $failure = self::assertRefused(
            LeadMother::contacted(),
            static function (Lead $lead) use ($amount): void {
                $lead->qualify(new Money($amount, Currency::EUR), self::clock());
            },
        );

        self::assertInstanceOf(EstimatedValueNotPositive::class, $failure);
        self::assertSame('estimated-value-not-positive', $failure->failureCode);
        self::assertSame('The estimated value of a qualified lead must be greater than zero.', $failure->getMessage());
    }

    public function test_a_closed_lead_refuses_even_the_owner_it_already_has(): void
    {
        $failure = self::assertRefused(LeadMother::converted(), static function (Lead $lead): void {
            $lead->assignOwner(SalesRepId::fromString(LeadMother::OWNER_ID), self::clock());
        });

        self::assertInstanceOf(LeadAlreadyClosed::class, $failure);
    }

    public function test_a_closed_lead_is_reported_before_its_missing_owner(): void
    {
        $lead = LeadMother::disqualified();
        self::assertNull($lead->ownerId);

        self::assertInstanceOf(
            LeadAlreadyClosed::class,
            self::assertRefused($lead, self::operations()['markContacted']),
        );
    }

    /**
     * @return iterable<string, array{LeadStatus, class-string<Failure>}>
     */
    public static function statusesReportedBeforeTheValue(): iterable
    {
        yield 'closed' => [LeadStatus::Converted, LeadAlreadyClosed::class];
        yield 'not contacted yet' => [LeadStatus::New, LeadNotContacted::class];
        yield 'qualified already' => [LeadStatus::Qualified, LeadNotContacted::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('statusesReportedBeforeTheValue')]
    public function test_a_wrong_status_is_reported_before_a_wrong_value(LeadStatus $status, string $type): void
    {
        $failure = self::assertRefused(LeadMother::inStatus($status), static function (Lead $lead): void {
            $lead->qualify(new Money(0, Currency::EUR), self::clock());
        });

        self::assertInstanceOf($type, $failure);
    }

    /**
     * @return array<string, \Closure(Lead): void>
     */
    private static function operations(): array
    {
        return [
            'assignOwner' => static function (Lead $lead): void {
                $lead->assignOwner(SalesRepId::fromString(self::OTHER_OWNER_ID), self::clock());
            },
            'markContacted' => static function (Lead $lead): void {
                $lead->markContacted(self::clock());
            },
            'qualify' => static function (Lead $lead): void {
                $lead->qualify(new Money(100, Currency::EUR), self::clock());
            },
            'disqualify' => static function (Lead $lead): void {
                $lead->disqualify(new DisqualificationReason('Chose a competitor.'), self::clock());
            },
            'convert' => static function (Lead $lead): void {
                $lead->convert(
                    CustomerId::fromString(LeadMother::CUSTOMER_ID),
                    DealId::fromString(LeadMother::DEAL_ID),
                    self::clock(),
                );
            },
        ];
    }

    private static function capture(InMemoryUniqueLeadEmailSpecification $uniqueEmail): Lead
    {
        return Lead::capture(
            LeadId::fromString('0193a1b2-0000-7000-8000-000000000002'),
            new PersonName('Ada', 'Nowak'),
            new Email(LeadMother::EMAIL),
            null,
            LeadSource::Website,
            $uniqueEmail,
            self::clock(),
        );
    }

    private static function uniqueAmong(Lead ...$leads): InMemoryUniqueLeadEmailSpecification
    {
        return new InMemoryUniqueLeadEmailSpecification(new InMemoryLeadRepository(...$leads));
    }

    /**
     * Runs the operation and checks that it failed and left the lead exactly as it was.
     *
     * @param \Closure(Lead): void $operation
     */
    private static function assertRefused(Lead $lead, \Closure $operation): Failure
    {
        $before = clone $lead;

        $failure = self::failureOf(static function () use ($operation, $lead): void {
            $operation($lead);
        });

        self::assertEquals($before, $lead);
        self::assertSame([], $lead->releaseEvents());

        return $failure;
    }

    /**
     * @param \Closure(): mixed $operation
     */
    private static function failureOf(\Closure $operation): Failure
    {
        try {
            $operation();
        } catch (Failure $failure) {
            return $failure;
        }

        self::fail('The operation was accepted.');
    }

    private static function assertChangedNow(Lead $lead): void
    {
        self::assertEquals(self::now(), $lead->updatedAt);
        self::assertEquals(new \DateTimeImmutable(LeadMother::CAPTURED_AT), $lead->createdAt);
    }

    private static function onlyEvent(Lead $lead): DomainEvent
    {
        $events = $lead->releaseEvents();
        self::assertCount(1, $events);

        return $events[0];
    }

    private static function clock(): FixedClock
    {
        return new FixedClock(self::NOW);
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
    }
}
