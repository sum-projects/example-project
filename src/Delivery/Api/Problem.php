<?php declare(strict_types=1);

namespace App\Delivery\Api;

use App\Shared\Application\Failure\Violation;

/**
 * An RFC 9457 problem details document, with the violations of a validation failure.
 */
final readonly class Problem
{
    /**
     * @param list<Violation>|null $violations
     */
    public function __construct(
        public string $type,
        public string $title,
        public int $status,
        public ?string $detail,
        public string $instance,
        public ?array $violations = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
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
