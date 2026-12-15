<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Elasticsearch;

use Elastic\Transport\NodePool\Node;
use Elastic\Transport\NodePool\Resurrect\ResurrectInterface;
use Override;

final readonly class AlwaysResurrect implements ResurrectInterface
{
    #[Override]
    public function ping(Node $node): bool
    {
        return true;
    }
}
