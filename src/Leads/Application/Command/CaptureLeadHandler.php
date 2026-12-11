<?php declare(strict_types=1);

namespace App\Leads\Application\Command;

use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Domain\CompanyName;
use App\Leads\Domain\Lead;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadRepository;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\PersonName;
use App\Leads\Domain\UniqueLeadEmailSpecification;
use App\Shared\Application\CommandHandler;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Email;

final readonly class CaptureLeadHandler implements CommandHandler
{
    public function __construct(
        private LeadRepository $leads,
        private UniqueLeadEmailSpecification $uniqueEmail,
        private Clock $clock,
    ) {
    }

    public function __invoke(CaptureLead $command): void
    {
        $lead = Lead::capture(
            LeadId::fromString($command->leadId),
            new PersonName($command->firstName, $command->lastName),
            new Email($command->email),
            null === $command->companyName ? null : new CompanyName($command->companyName),
            LeadSource::fromName($command->source),
            $this->uniqueEmail,
            $this->clock,
        );

        $this->leads->save($lead);
    }
}
