<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\EventBus;
use Override;

final class RecordingEventBus implements EventBus
{
    /** @var list<object> */
    public private(set) array $published = [];

    #[Override]
    public function publish(object $event): void
    {
        $this->published[] = $event;
    }
}
