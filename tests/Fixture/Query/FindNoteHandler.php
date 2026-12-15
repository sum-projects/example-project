<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class FindNoteHandler implements QueryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(FindNote $query): NoteView
    {
        $row = $this->connection->fetchAssociative('SELECT id, text, acknowledged FROM tests_note WHERE id = ?', [$query->id]);
        if (false === $row) {
            throw new RuntimeException('No such note.');
        }

        return new NoteView(Sql::text($row, 'id'), Sql::text($row, 'text'), (bool) $row['acknowledged']);
    }
}
