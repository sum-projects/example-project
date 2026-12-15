<?php declare(strict_types=1);

namespace App\Delivery\Api\ProblemDetails;

use App\Shared\Application\Failure\Violation;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(
    description: 'An RFC 9457 problem details document.',
    required: ['type', 'title', 'status', 'instance'],
)]
final readonly class Problem implements JsonSerializable
{
    /**
     * @param list<Violation>|null $violations
     */
    public function __construct(
        #[OA\Property(description: 'The base URI and the failure code, or about:blank for an error without a code.', example: 'https://crm.example/problems/lead-not-qualified')]
        public string $type,
        #[OA\Property(example: 'Lead not qualified')]
        public string $title,
        #[OA\Property(example: 409)]
        public int $status,
        #[OA\Property(example: '/api/v1/leads/0193a1b2-0000-7000-8000-000000000000/convert')]
        public string $instance,
        #[OA\Property(description: 'Absent from a server error and from an error of routing.', example: 'Only a qualified lead can be converted; the lead is in status "contacted".')]
        public ?string $detail,
        #[OA\Property(
            description: 'Present on validation-failed only.',
            items: new OA\Items(
                required: ['property', 'message'],
                properties: [
                    new OA\Property(property: 'property', type: 'string', example: 'estimatedValue.amount'),
                    new OA\Property(property: 'message', type: 'string', example: 'This value should be positive.'),
                ],
                type: 'object',
            ),
        )]
        public ?array $violations,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function jsonSerialize(): array
    {
        $document = ['type' => $this->type, 'title' => $this->title, 'status' => $this->status];

        if (null !== $this->detail) {
            $document['detail'] = $this->detail;
        }

        $document['instance'] = $this->instance;

        if (null !== $this->violations) {
            $document['violations'] = array_map(
                static fn (Violation $violation): array => ['property' => $violation->property, 'message' => $violation->message],
                $this->violations,
            );
        }

        return $document;
    }
}
