<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;
use Doctrine\DBAL\Connection;

/**
 * A query handler that breaks Q1.
 */
final readonly class FindNoteThatWritesHandler implements QueryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(FindNoteThatWrites $query): NoteView
    {
        $this->connection->executeStatement('INSERT INTO tests_audit (entry) VALUES (?)', ['written by a query']);

        return new NoteView($query->id, '', false);
    }
}
