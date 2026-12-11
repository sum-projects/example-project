<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;

final readonly class FindNoteWithWrongResultHandler implements QueryHandler
{
    public function __invoke(FindNoteWithWrongResult $query): OtherView
    {
        return new OtherView();
    }
}
