<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\LeadId;
use App\Customers\Domain\PersonName;
use App\Shared\Domain\Email;
use App\Tests\Support\FixedClock;

final class CustomerBuilder
{
    private string $id = CustomerMother::ID;
    private string $leadId = CustomerMother::LEAD_ID;
    private string $firstName = 'Ada';
    private string $lastName = 'Nowak';
    private string $email = CustomerMother::EMAIL;
    private ?string $companyName = 'Example Ltd';
    private string $registeredAt = CustomerMother::REGISTERED_AT;
    private bool $archived = false;

    private function __construct()
    {
    }

    public static function aCustomer(): self
    {
        return new self();
    }

    public function withId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function withLeadId(string $leadId): self
    {
        $this->leadId = $leadId;

        return $this;
    }

    public function withName(string $firstName, string $lastName): self
    {
        $this->firstName = $firstName;
        $this->lastName = $lastName;

        return $this;
    }

    public function withEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function withCompany(?string $companyName): self
    {
        $this->companyName = $companyName;

        return $this;
    }

    public function registeredAt(string $registeredAt): self
    {
        $this->registeredAt = $registeredAt;

        return $this;
    }

    public function archived(): self
    {
        $this->archived = true;

        return $this;
    }

    public function build(): Customer
    {
        $customer = Customer::registerFromLead(
            CustomerId::fromString($this->id),
            LeadId::fromString($this->leadId),
            new PersonName($this->firstName, $this->lastName),
            new Email($this->email),
            null === $this->companyName ? null : new CompanyName($this->companyName),
            new FixedClock($this->registeredAt),
        );

        if ($this->archived) {
            $customer->archive(new FixedClock(CustomerMother::ARCHIVED_AT));
        }

        $customer->releaseEvents();

        return $customer;
    }
}
