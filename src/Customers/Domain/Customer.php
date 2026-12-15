<?php declare(strict_types=1);

namespace App\Customers\Domain;

use App\Customers\Domain\Event\CustomerArchived;
use App\Customers\Domain\Event\CustomerRegistered;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Shared\Domain\AggregateRoot;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Email;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'customer', schema: 'customers')]
#[ORM\Index(name: 'customer_created_at_id_idx', columns: ['created_at', 'id'])]
final class Customer extends AggregateRoot
{
    #[ORM\Column(type: 'string', length: 20, enumType: CustomerStatus::class)]
    public private(set) CustomerStatus $status = CustomerStatus::Active;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) DateTimeImmutable $updatedAt;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    public private(set) int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'customers_customer_id')]
        public private(set) CustomerId $id,
        #[ORM\Embedded(class: PersonName::class, columnPrefix: false)]
        public private(set) PersonName $name,
        #[ORM\Column(type: 'email')]
        public private(set) Email $email,
        #[ORM\Column(type: 'customers_company_name', nullable: true)]
        public private(set) ?CompanyName $companyName,
        #[ORM\Column(type: 'customers_lead_id')]
        public private(set) LeadId $leadId,
        #[ORM\Column(type: 'datetimetz_immutable')]
        public private(set) DateTimeImmutable $createdAt,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function registerFromLead(
        CustomerId $id,
        LeadId $leadId,
        PersonName $name,
        Email $email,
        ?CompanyName $companyName,
        Clock $clock,
    ): self {
        $now = $clock->now();
        $customer = new self($id, $name, $email, $companyName, $leadId, $now);
        $customer->record(new CustomerRegistered($id, $leadId, $name, $email, $companyName, $now));

        return $customer;
    }

    public function archive(Clock $clock): void
    {
        if (CustomerStatus::Archived === $this->status) {
            throw CustomerAlreadyArchived::becauseArchivedBefore();
        }

        $now = $clock->now();
        $this->status = CustomerStatus::Archived;
        $this->updatedAt = $now;
        $this->record(new CustomerArchived($this->id, $now));
    }
}
