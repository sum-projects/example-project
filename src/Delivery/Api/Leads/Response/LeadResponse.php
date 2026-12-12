<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads\Response;

use App\Delivery\Api\Resource\MoneyResponse;
use App\Leads\Contracts\Query\LeadView;
use OpenApi\Attributes as OA;

#[OA\Schema(required: [
    'id', 'firstName', 'lastName', 'email', 'companyName', 'source', 'status',
    'ownerId', 'estimatedValue', 'disqualificationReason', 'createdAt', 'updatedAt',
])]
final readonly class LeadResponse
{
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[OA\Property(example: 'Ada')]
        public string $firstName,
        #[OA\Property(example: 'Nowak')]
        public string $lastName,
        #[OA\Property(format: 'email', example: 'ada@example.com')]
        public string $email,
        #[OA\Property(example: 'Example Ltd')]
        public ?string $companyName,
        #[OA\Property(enum: ['website', 'referral', 'event', 'cold_call', 'other'])]
        public string $source,
        #[OA\Property(enum: ['new', 'contacted', 'qualified', 'converted', 'disqualified'])]
        public string $status,
        #[OA\Property(format: 'uuid')]
        public ?string $ownerId,
        public ?MoneyResponse $estimatedValue,
        public ?string $disqualificationReason,
        #[OA\Property(format: 'date-time', example: '2026-11-14T10:00:00Z')]
        public string $createdAt,
        #[OA\Property(format: 'date-time', example: '2026-11-14T12:30:00Z')]
        public string $updatedAt,
    ) {
    }

    public static function fromView(LeadView $lead): self
    {
        return new self(
            id: $lead->id,
            firstName: $lead->firstName,
            lastName: $lead->lastName,
            email: $lead->email,
            companyName: $lead->companyName,
            source: $lead->source,
            status: $lead->status,
            ownerId: $lead->ownerId,
            estimatedValue: null === $lead->estimatedValueAmount || null === $lead->estimatedValueCurrency
                ? null
                : new MoneyResponse($lead->estimatedValueAmount, $lead->estimatedValueCurrency),
            disqualificationReason: $lead->disqualificationReason,
            createdAt: $lead->createdAt,
            updatedAt: $lead->updatedAt,
        );
    }
}
