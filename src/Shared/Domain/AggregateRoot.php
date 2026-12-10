<?php declare(strict_types=1);

namespace App\Shared\Domain;

/*
 * No constructor: the ORM hydrates an aggregate without calling one, and the
 * default value of the property is enough to start recording.
 */
abstract class AggregateRoot
{
    /** @var list<DomainEvent> */
    private array $recordedEvents = [];

    final protected function record(DomainEvent $event): void
    {
        $this->recordedEvents[] = $event;
    }

    /**
     * @return list<DomainEvent>
     */
    final public function releaseEvents(): array
    {
        $events = $this->recordedEvents;
        $this->recordedEvents = [];

        return $events;
    }
}
