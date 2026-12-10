<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

use App\Shared\Application\QueryHandler;

/**
 * Answers with a class other than the one the caller asks for.
 */
final readonly class FindNoteWithWrongResultHandler implements QueryHandler
{
    public function __invoke(FindNoteWithWrongResult $query): OtherView
    {
        return new OtherView();
    }
}
