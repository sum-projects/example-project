<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;
use App\Tests\Support\LostConnection;
use Doctrine\DBAL\Connection;

/**
 * The query does its work, the database drops the connection under it, and then it answers.
 */
final readonly class FindNoteAndLoseConnectionHandler implements QueryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(FindNoteAndLoseConnection $query): NoteView
    {
        LostConnection::of($this->connection);

        return new NoteView($query->id, 'seen', false);
    }
}
