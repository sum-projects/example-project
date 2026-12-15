<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\CommandBus;
use Override;

final class RecordingCommandBus implements CommandBus
{
    /** @var list<object> */
    public private(set) array $dispatched = [];

    #[Override]
    public function dispatch(object $command): void
    {
        $this->dispatched[] = $command;
    }
}
