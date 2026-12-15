<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;
use App\Tests\Support\LostConnection;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class FindNoteThenFailHandler implements QueryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(FindNoteThenFail $query): NoteView
    {
        LostConnection::of($this->connection);

        throw new RuntimeException('The query failed.');
    }
}
