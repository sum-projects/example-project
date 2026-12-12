<?php declare(strict_types=1);

namespace App\Tests\Support\Sales;

use App\Leads\Contracts\Event\LeadConvertedV1;
use App\Sales\Application\Projection\DealProjectionDue;
use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Contracts\Command\LoseDeal;
use App\Sales\Contracts\Command\WinDeal;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\GetDeal;
use App\Sales\Domain\DealStage;
use App\Shared\Application\CommandBus;
use App\Shared\Application\QueryBus;
use App\Tests\Support\Leads\LeadConvertedMother;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

trait SalesThroughTheBus
{
    use TheDealsIndex;

    abstract protected function commands(): CommandBus;

    abstract protected function queries(): QueryBus;

    abstract protected function connection(): Connection;

    abstract protected function uuid(): string;

    abstract protected function service(string $id): object;

    protected function receiveFromTheSalesQueue(LeadConvertedV1 $event): void
    {
        $bus = $this->service('tests.event_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new Envelope($event, [new ReceivedStamp('sales')]));
    }

    protected function projected(string ...$dealIds): void
    {
        $bus = $this->service('tests.event_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        foreach ($dealIds as $dealId) {
            $bus->dispatch(new Envelope(new DealProjectionDue($dealId), [new ReceivedStamp('sales')]));
        }

        $this->refreshTheDealsIndex();
    }

    protected function emptyTheOutbox(): void
    {
        $this->connection()->executeStatement('DELETE FROM shared.outbox');
    }

    /**
     * @return list<array{name: string, body: array<string, mixed>}>
     */
    protected function outboxMessages(): array
    {
        $messages = [];
        foreach ($this->connection()->fetchAllAssociative("SELECT headers::jsonb ->> 'type' AS name, body FROM shared.outbox ORDER BY id") as $row) {
            $body = json_decode(Sql::text($row, 'body'), true, 512, \JSON_THROW_ON_ERROR);
            self::assertIsArray($body);
            $messages[] = ['name' => Sql::text($row, 'name'), 'body' => array_combine(array_map(strval(...), array_keys($body)), $body)];
        }

        return $messages;
    }

    protected function opened(
        ?string $dealId = null,
        ?string $customerId = null,
        ?string $ownerId = null,
        ?string $leadId = null,
        ?string $companyName = 'Example Ltd',
        int $valueAmount = DealMother::VALUE_AMOUNT,
        string $valueCurrency = 'EUR',
    ): string {
        $dealId ??= $this->uuid();
        $this->receiveFromTheSalesQueue(LeadConvertedMother::event(
            customerId: $customerId ?? $this->uuid(),
            leadId: $leadId ?? $this->uuid(),
            companyName: $companyName,
            dealId: $dealId,
            ownerId: $ownerId ?? DealMother::OWNER_ID,
            estimatedValueAmount: $valueAmount,
            estimatedValueCurrency: $valueCurrency,
        ));

        return $dealId;
    }

    protected function dealInStage(DealStage $stage): string
    {
        $id = $this->opened();

        $advances = match ($stage) {
            DealStage::Discovery, DealStage::Lost => 0,
            DealStage::Proposal => 1,
            DealStage::Negotiation, DealStage::Won => 2,
        };
        for ($advance = 0; $advance < $advances; ++$advance) {
            $this->commands()->dispatch(new AdvanceDeal($id));
        }

        match ($stage) {
            DealStage::Won => $this->commands()->dispatch(new WinDeal($id)),
            DealStage::Lost => $this->commands()->dispatch(new LoseDeal($id, DealMother::LOSS_REASON)),
            default => null,
        };

        return $id;
    }

    protected function deal(string $id): DealView
    {
        return $this->queries()->ask(new GetDeal($id), DealView::class);
    }

    protected function dealCount(): int
    {
        return Sql::int($this->connection(), 'SELECT COUNT(*) FROM sales.deal');
    }
}
