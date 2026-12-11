<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Leads\Contracts\Query\LeadView;

/**
 * The representation of a lead in the Api channel (docs/04-api.md), made from the view of the module.
 */
final readonly class LeadResponse
{
    /**
     * @return array<string, mixed>
     */
    public static function of(LeadView $lead): array
    {
        return [
            'id' => $lead->id,
            'firstName' => $lead->firstName,
            'lastName' => $lead->lastName,
            'email' => $lead->email,
            'companyName' => $lead->companyName,
            'source' => $lead->source,
            'status' => $lead->status,
            'ownerId' => $lead->ownerId,
            'estimatedValue' => null === $lead->estimatedValueAmount || null === $lead->estimatedValueCurrency
                ? null
                : ['amount' => $lead->estimatedValueAmount, 'currency' => $lead->estimatedValueCurrency],
            'disqualificationReason' => $lead->disqualificationReason,
            'createdAt' => $lead->createdAt,
            'updatedAt' => $lead->updatedAt,
        ];
    }
}
