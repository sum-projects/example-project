<?php declare(strict_types=1);

namespace App\Leads\Application\EventHandler;

use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Leads\Domain\Event\LeadConverted;
use App\Shared\Application\EventBus;
use App\Shared\Application\EventHandler;
use DateTimeZone;

final readonly class PublishLeadConverted implements EventHandler
{
    private const string ISO_8601_IN_UTC_TO_THE_SECOND = 'Y-m-d\TH:i:s\Z';

    public function __construct(private EventBus $events)
    {
    }

    public function __invoke(LeadConverted $event): void
    {
        $this->events->publish(new LeadConvertedV1(
            leadId: $event->leadId->value,
            customerId: $event->customerId->value,
            dealId: $event->dealId->value,
            firstName: $event->name->firstName,
            lastName: $event->name->lastName,
            email: $event->email->value,
            companyName: $event->companyName?->value,
            ownerId: $event->ownerId->value,
            estimatedValueAmount: $event->estimatedValue->amount,
            estimatedValueCurrency: $event->estimatedValue->currency->value,
            occurredAt: $event->occurredAt->setTimezone(new DateTimeZone('UTC'))->format(self::ISO_8601_IN_UTC_TO_THE_SECOND),
        ));
    }
}
