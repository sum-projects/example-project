<?php declare(strict_types=1);

namespace App\Tests\Support\Logging;

use Monolog\Handler\TestHandler;

/**
 * The records the application logged since the kernel booted.
 */
final class CapturedLogs extends TestHandler
{
}
