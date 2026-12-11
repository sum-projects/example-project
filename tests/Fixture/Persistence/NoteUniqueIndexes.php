<?php declare(strict_types=1);

namespace App\Tests\Fixture\Persistence;

use App\Shared\Infrastructure\Bus\UniqueIndexFailures;

/**
 * The failures of the unique indexes that the tests of the transaction middleware create on the
 * fixture tables. The container finds this class by its interface, as it finds a module's registry.
 */
final readonly class NoteUniqueIndexes implements UniqueIndexFailures
{
    public const string NOTE_TEXT = 'tests_note_text_unique';
    public const string AUDIT_ENTRY = 'tests_audit_entry_unique';

    #[\Override]
    public function failures(): array
    {
        return [
            self::NOTE_TEXT => NoteTextTaken::byAnotherNote(...),
            self::AUDIT_ENTRY => AuditEntryRepeated::once(...),
        ];
    }
}
