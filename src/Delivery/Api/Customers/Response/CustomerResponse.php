<?php declare(strict_types=1);

namespace App\Delivery\Api\Customers\Response;

use App\Customers\Contracts\Query\CustomerView;
use OpenApi\Attributes as OA;

#[OA\Schema(required: ['id', 'firstName', 'lastName', 'email', 'companyName', 'status', 'leadId', 'createdAt', 'updatedAt'])]
final readonly class CustomerResponse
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
        #[OA\Property(enum: ['active', 'archived'])]
        public string $status,
        #[OA\Property(format: 'uuid')]
        public string $leadId,
        #[OA\Property(format: 'date-time', example: '2026-11-14T12:30:01Z')]
        public string $createdAt,
        #[OA\Property(format: 'date-time', example: '2026-11-14T12:30:01Z')]
        public string $updatedAt,
    ) {
    }

    public static function fromView(CustomerView $customer): self
    {
        return new self(
            id: $customer->id,
            firstName: $customer->firstName,
            lastName: $customer->lastName,
            email: $customer->email,
            companyName: $customer->companyName,
            status: $customer->status,
            leadId: $customer->leadId,
            createdAt: $customer->createdAt,
            updatedAt: $customer->updatedAt,
        );
    }
}
