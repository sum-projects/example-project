<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Search;

use App\Sales\Application\Projection\DealDocument;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DealIndex
{
    public const int MAPPING_VERSION = 1;
    public const int MAX_RESULT_WINDOW = 10_000;

    public function __construct(#[Autowire(param: 'sales.deals_index_alias')] private string $alias)
    {
    }

    public function alias(): string
    {
        return $this->alias;
    }

    public function initialName(): string
    {
        return \sprintf('%s_v%d', $this->alias, self::MAPPING_VERSION);
    }

    public function rebuiltName(DateTimeImmutable $at): string
    {
        return \sprintf('%s_v%d_%s', $this->alias, self::MAPPING_VERSION, $at->format('YmdHis'));
    }

    public function namePattern(): string
    {
        return $this->alias.'_v*';
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'settings' => [
                'index' => [
                    'number_of_shards' => 1,
                    'auto_expand_replicas' => '0-1',
                    'max_result_window' => self::MAX_RESULT_WINDOW,
                ],
                'analysis' => [
                    'normalizer' => [
                        'lowercase_keyword' => ['type' => 'custom', 'filter' => ['lowercase']],
                    ],
                ],
            ],
            'mappings' => [
                'dynamic' => 'strict',
                '_meta' => ['mapping_version' => self::MAPPING_VERSION],
                'properties' => [
                    'id' => ['type' => 'keyword', 'normalizer' => 'lowercase_keyword'],
                    'customerId' => ['type' => 'keyword', 'normalizer' => 'lowercase_keyword'],
                    'ownerId' => ['type' => 'keyword', 'normalizer' => 'lowercase_keyword'],
                    'stage' => ['type' => 'keyword'],
                    'createdAt' => ['type' => 'date'],
                    'leadId' => self::stored('keyword'),
                    'title' => self::stored('keyword'),
                    'valueAmount' => self::stored('long'),
                    'valueCurrency' => self::stored('keyword'),
                    'lossReason' => self::stored('keyword'),
                    'updatedAt' => self::stored('date'),
                    'closedAt' => self::stored('date'),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function source(DealDocument $document): array
    {
        return [
            'id' => $document->id,
            'customerId' => $document->customerId,
            'leadId' => $document->leadId,
            'title' => $document->title,
            'valueAmount' => $document->valueAmount,
            'valueCurrency' => $document->valueCurrency,
            'stage' => $document->stage,
            'ownerId' => $document->ownerId,
            'lossReason' => $document->lossReason,
            'createdAt' => $document->createdAt,
            'updatedAt' => $document->updatedAt,
            'closedAt' => $document->closedAt,
        ];
    }

    /**
     * @return array{type: string, index: false, doc_values: false}
     */
    private static function stored(string $type): array
    {
        return ['type' => $type, 'index' => false, 'doc_values' => false];
    }
}
