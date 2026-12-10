<?php declare(strict_types=1);

namespace App\Tests\Fixture\Query;

final readonly class FindNoteThenFail
{
    public function __construct(public string $id)
    {
    }
}
