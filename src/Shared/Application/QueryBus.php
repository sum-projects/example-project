<?php declare(strict_types=1);

namespace App\Shared\Application;

interface QueryBus
{
    /**
     * @template TResult of object
     *
     * @param class-string<TResult> $resultType
     *
     * @return TResult
     */
    public function ask(object $query, string $resultType): object;
}
