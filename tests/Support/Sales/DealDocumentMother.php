<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Sales\Application\Projection\DealDocument;

final readonly class DealDocumentMother
{
    public const int VERSION_WHEN_OPENED = 1;
    public const int VERSION_IN_PROPOSAL = 2;
    public const int VERSION_WHEN_LOST = 3;

    public static function inDiscovery(string $id = DealMother::ID, string $title = DealMother::TITLE): DealDocument
    {
        return self::document($id, $title, 'discovery', DealMother::OPENED_AT, self::VERSION_WHEN_OPENED);
    }

    public static function inProposal(string $id = DealMother::ID): DealDocument
    {
        return self::document($id, DealMother::TITLE, 'proposal', DealMother::PROPOSAL_AT, self::VERSION_IN_PROPOSAL);
    }

    public static function lost(string $id = DealMother::ID): DealDocument
    {
        return self::document($id, DealMother::TITLE, 'lost', DealMother::CLOSED_AT, self::VERSION_WHEN_LOST, DealMother::LOSS_REASON, DealMother::CLOSED_AT);
    }

    private static function document(
        string $id,
        string $title,
        string $stage,
        string $updatedAt,
        int $version,
        ?string $lossReason = null,
        ?string $closedAt = null,
    ): DealDocument {
        return new DealDocument(
            id: $id,
            customerId: DealMother::CUSTOMER_ID,
            leadId: DealMother::LEAD_ID,
            title: $title,
            valueAmount: DealMother::VALUE_AMOUNT,
            valueCurrency: DealMother::VALUE_CURRENCY->value,
            stage: $stage,
            ownerId: DealMother::OWNER_ID,
            lossReason: $lossReason,
            createdAt: DealMother::OPENED_AT,
            updatedAt: $updatedAt,
            closedAt: $closedAt,
            version: $version,
        );
    }
}
