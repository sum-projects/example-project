<?php declare(strict_types=1);

namespace App\Tests\Fixture\Command;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventBus;
use App\Tests\Fixture\Domain\Note;
use App\Tests\Fixture\Event\NoteStatsPublished;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PublishNoteStatsHandler implements CommandHandler
{
    public function __construct(
        private EntityManagerInterface $entities,
        private EventBus $events,
    ) {
    }

    public function __invoke(PublishNoteStats $command): void
    {
        $this->entities->persist(Note::write($command->id, 'stats'));
        $this->events->publish(new NoteStatsPublished($command->id, 1, $command->ratio, true, null));
    }
}
