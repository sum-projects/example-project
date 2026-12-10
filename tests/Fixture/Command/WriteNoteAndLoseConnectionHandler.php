<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Support\Sql;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saves a note, and then the database drops the connection under the command, as a restart or a
 * network failure would, and the handler fails. The transaction cannot be rolled back, because
 * there is nothing left to roll it back on.
 */
final readonly class WriteNoteAndLoseConnectionHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private Connection $connection,
    ) {
    }

    public function __invoke(WriteNoteAndLoseConnection $command): never
    {
        $this->entities->persist(Note::write($command->id, $command->text));
        $this->entities->flush();

        $backend = Sql::int($this->connection, 'SELECT pg_backend_pid()');
        $url = $_SERVER['DATABASE_URL'] ?? null;
        \assert(\is_string($url));
        $other = DriverManager::getConnection([...new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url), 'dbname' => 'app_test']);
        $other->executeStatement('SELECT pg_terminate_backend(?)', [$backend]);
        $other->close();

        throw new \RuntimeException('The command failed after the connection was lost.');
    }
}
