<?php declare(strict_types=1);

namespace App\Tests\Fixture\Domain;

use App\Shared\Domain\AggregateRoot;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tests_note')]
final class Note extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 255)]
    private string $text;

    #[ORM\Column(type: 'boolean')]
    private bool $acknowledged = false;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    private function __construct()
    {
    }

    public static function write(string $id, string $text): self
    {
        $note = new self();
        $note->id = $id;
        $note->text = $text;
        $note->record(new NoteWritten($id, $text, new DateTimeImmutable('2026-01-01T00:00:00+00:00')));

        return $note;
    }

    public function edit(string $text): void
    {
        if ($this->text === $text) {
            return;
        }

        $this->text = $text;
        $this->record(new NoteEdited($this->id, $text, new DateTimeImmutable('2026-01-01T00:00:01+00:00')));
    }

    public function acknowledge(): void
    {
        $this->acknowledged = true;
    }

    public function discard(): void
    {
        $this->record(new NoteDiscarded($this->id, new DateTimeImmutable('2026-01-01T00:00:02+00:00')));
    }
}
