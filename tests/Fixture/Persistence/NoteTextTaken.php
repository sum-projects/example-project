<?php declare(strict_types=1);

namespace App\Tests\Fixture\Persistence;

use App\Shared\Domain\Failure\Conflict;

final class NoteTextTaken extends Conflict
{
    public const string CODE = 'note-text-taken';

    public static function byAnotherNote(): self
    {
        return new self(self::CODE, 'Another note has this text.');
    }
}
