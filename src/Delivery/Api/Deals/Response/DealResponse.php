<?php declare(strict_types=1);

namespace App\Delivery\Api\Deals\Response;

use App\Delivery\Api\Resource\MoneyResponse;
use App\Sales\Contracts\Query\DealView;
use OpenApi\Attributes as OA;

#[OA\Schema(required: [
    'id', 'customerId', 'leadId', 'title', 'value', 'stage', 'ownerId',
    'lossReason', 'createdAt', 'updatedAt', 'closedAt',
])]
final readonly class DealResponse
{
    private function __construct(
        #[OA\Property(format: 'uuid')]
        public string $id,
        #[OA\Property(format: 'uuid')]
        public string $customerId,
        #[OA\Property(format: 'uuid')]
        public string $leadId,
        #[OA\Property(example: 'Example Ltd - initial deal')]
        public string $title,
        public MoneyResponse $value,
        #[OA\Property(enum: ['discovery', 'proposal', 'negotiation', 'won', 'lost'])]
        public string $stage,
        #[OA\Property(format: 'uuid')]
        public string $ownerId,
        #[OA\Property(example: 'The customer chose another supplier.')]
        public ?string $lossReason,
        #[OA\Property(format: 'date-time', example: '2026-11-14T12:30:01Z')]
        public string $createdAt,
        #[OA\Property(format: 'date-time', example: '2026-11-20T09:15:00Z')]
        public string $updatedAt,
        #[OA\Property(format: 'date-time', example: '2026-11-20T09:15:00Z')]
        public ?string $closedAt,
    ) {
    }

    public static function fromView(DealView $deal): self
    {
        return new self(
            id: $deal->id,
            customerId: $deal->customerId,
            leadId: $deal->leadId,
            title: $deal->title,
            value: new MoneyResponse($deal->valueAmount, $deal->valueCurrency),
            stage: $deal->stage,
            ownerId: $deal->ownerId,
            lossReason: $deal->lossReason,
            createdAt: $deal->createdAt,
            updatedAt: $deal->updatedAt,
            closedAt: $deal->closedAt,
        );
    }
}
