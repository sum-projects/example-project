<?php declare(strict_types=1);

namespace App\Tests\Support\Wiring;

use App\Shared\Application\QueryHandler;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;

final readonly class DuplicateFindNoteHandler implements QueryHandler
{
    public function __invoke(FindNote $query): NoteView
    {
        return new NoteView($query->id, '', false);
    }
}
