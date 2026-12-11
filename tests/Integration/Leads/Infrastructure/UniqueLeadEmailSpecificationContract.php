<?php declare(strict_types=1);

namespace App\Tests\Integration\Leads\Infrastructure;

use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadStatus;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Domain\Email;
use App\Tests\Support\Leads\LeadBuilder;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What every implementation of the check says about an address: it is taken by a lead that is not
 * closed, and by no other. The test class says how to store a lead.
 */
trait UniqueLeadEmailSpecificationContract
{
    abstract protected function specification(): UniqueLeadEmailSpecification;

    abstract protected function store(Lead $lead): void;

    /**
     * @return iterable<string, array{LeadStatus}>
     */
    public static function provideStatuses(): iterable
    {
        foreach (LeadStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    public function test_an_address_nobody_has_is_free(): void
    {
        self::assertTrue($this->specification()->isSatisfiedBy(new Email('ada@example.com')));
    }

    #[DataProvider('provideStatuses')]
    public function test_an_address_is_taken_by_a_lead_that_is_not_closed_and_free_again_when_it_is_closed(LeadStatus $status): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('ada@example.com')->inStatus($status)->build());

        self::assertSame($status->isTerminal(), $this->specification()->isSatisfiedBy(new Email('ada@example.com')));
    }

    public function test_the_address_of_another_lead_does_not_take_it(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('grace@example.com')->build());

        self::assertTrue($this->specification()->isSatisfiedBy(new Email('ada@example.com')));
    }

    public function test_an_address_is_compared_as_it_is_normalised(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('Ada.Nowak@Example.COM')->build());

        self::assertFalse($this->specification()->isSatisfiedBy(new Email('  ada.nowak@example.com ')));
        self::assertFalse($this->specification()->isSatisfiedBy(new Email('ADA.NOWAK@EXAMPLE.COM')));
    }

    public function test_a_closed_lead_does_not_hide_an_open_one_with_the_same_address(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('ada@example.com')->inStatus(LeadStatus::Disqualified)->build());
        $this->store(LeadBuilder::aLead()->withEmail('ada@example.com')->inStatus(LeadStatus::Contacted)->build());

        self::assertFalse($this->specification()->isSatisfiedBy(new Email('ada@example.com')));
    }

    public function test_an_address_that_only_contains_the_taken_one_is_free(): void
    {
        $this->store(LeadBuilder::aLead()->withEmail('ada@example.com')->build());

        self::assertTrue($this->specification()->isSatisfiedBy(new Email('xada@example.com')));
        self::assertTrue($this->specification()->isSatisfiedBy(new Email('ada@example.com.pl')));
    }
}
