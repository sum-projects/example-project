<?php declare(strict_types=1);

namespace App\Tests\Fixture\Event;

use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use Override;

final readonly class FixtureIntegrationEvents implements IntegrationEventMap
{
    public const string NOTE_WRITTEN = 'tests.note_written.v1';
    public const string NOTE_STATS = 'tests.note_stats.v1';

    #[Override]
    public function events(): array
    {
        return [
            self::NOTE_WRITTEN => NoteWrittenIntegrationEvent::class,
            self::NOTE_STATS => NoteStatsPublished::class,
        ];
    }
}
