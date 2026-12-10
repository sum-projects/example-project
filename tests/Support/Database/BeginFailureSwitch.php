<?php declare(strict_types=1);

namespace App\Tests\Support\Database;

/**
 * How many of the next BEGINs fail.
 */
final class BeginFailureSwitch
{
    public int $failures = 0;
}
