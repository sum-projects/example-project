<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use App\Sales\Contracts\Query\DealList;
use App\Sales\Contracts\Query\DealView;
use App\Sales\Contracts\Query\ListDeals;
use Elastic\Elasticsearch\Client;
use stdClass;
use UnexpectedValueException;

final readonly class ElasticsearchDealListing
{
    public function __construct(
        private Client $client,
        private DealIndex $index,
    ) {
    }

    public function list(ListDeals $query): DealList
    {
        $from = ($query->page - 1) * $query->perPage;

        if ($from + $query->perPage > DealIndex::MAX_RESULT_WINDOW) {
            $total = $this->count($query);

            if ($from >= $total) {
                return new DealList([], $query->page, $query->perPage, $total);
            }

            throw new DealPageBeyondSearchWindow($from, $total);
        }

        $result = DealSearchCall::run(fn (): mixed => $this->client->search([
            'index' => $this->index->alias(),
            'body' => [
                'query' => self::filters($query),
                'sort' => [['createdAt' => 'desc'], ['id' => 'desc']],
                'from' => $from,
                'size' => $query->perPage,
                'track_total_hits' => true,
            ],
        ]));

        $hits = self::map($result['hits'] ?? null);
        $items = [];

        foreach (self::entries($hits['hits'] ?? null) as $hit) {
            $items[] = self::view(self::map(self::map($hit)['_source'] ?? null));
        }

        return new DealList($items, $query->page, $query->perPage, self::integer(self::map($hits['total'] ?? null)['value'] ?? null));
    }

    private function count(ListDeals $query): int
    {
        $result = DealSearchCall::run(fn (): mixed => $this->client->count([
            'index' => $this->index->alias(),
            'body' => ['query' => self::filters($query)],
        ]));

        return self::integer($result['count'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private static function filters(ListDeals $query): array
    {
        $terms = array_filter([
            'stage' => $query->stage,
            'customerId' => $query->customerId,
            'ownerId' => $query->ownerId,
        ], static fn (?string $value): bool => null !== $value);

        if ([] === $terms) {
            return ['match_all' => new stdClass()];
        }

        return ['bool' => ['filter' => array_map(
            static fn (string $field, string $value): array => ['term' => [$field => $value]],
            array_keys($terms),
            $terms,
        )]];
    }

    /**
     * @param array<mixed> $source
     */
    private static function view(array $source): DealView
    {
        return new DealView(
            self::text($source['id'] ?? null),
            self::text($source['customerId'] ?? null),
            self::text($source['leadId'] ?? null),
            self::text($source['title'] ?? null),
            self::integer($source['valueAmount'] ?? null),
            self::text($source['valueCurrency'] ?? null),
            self::text($source['stage'] ?? null),
            self::text($source['ownerId'] ?? null),
            null === ($source['lossReason'] ?? null) ? null : self::text($source['lossReason']),
            self::text($source['createdAt'] ?? null),
            self::text($source['updatedAt'] ?? null),
            null === ($source['closedAt'] ?? null) ? null : self::text($source['closedAt']),
        );
    }

    /**
     * @return array<mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * @return list<mixed>
     */
    private static function entries(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw new UnexpectedValueException('A field of a deal document is not a string.');
    }

    private static function integer(mixed $value): int
    {
        return \is_int($value) ? $value : throw new UnexpectedValueException('A field of a deal document is not an integer.');
    }
}
