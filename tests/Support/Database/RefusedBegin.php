<?php declare(strict_types=1);

namespace App\Tests\Support\Database;

use Doctrine\DBAL\Driver\Exception;

/**
 * A driver error that DBAL does not take for a lost connection.
 */
final class RefusedBegin extends \RuntimeException implements Exception
{
    #[\Override]
    public function getSQLState(): ?string
    {
        return null;
    }
}
