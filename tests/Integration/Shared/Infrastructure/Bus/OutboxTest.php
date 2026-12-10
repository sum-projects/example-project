<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\WriteAndEditNote;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Command\WriteNoteAndFail;
use App\Tests\Fixture\Domain\NoteEdited;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;

final class OutboxTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    public function test_a_successful_command_leaves_one_row_in_the_outbox(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertCount(1, $this->outbox());
    }

    public function test_the_row_carries_the_name_of_the_event_and_a_body_equal_to_it(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));

        $row = $this->outbox()[0];
        $headers = json_decode(Sql::text($row, 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($headers);
        self::assertSame('tests.note_written.v1', $headers['type']);
        self::assertSame(['id' => $id, 'text' => 'hello'], json_decode(Sql::text($row, 'body'), true, 512, \JSON_THROW_ON_ERROR));
    }

    public function test_the_row_carries_a_version_7_uuid_as_the_id_of_the_event(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        $headers = json_decode(Sql::text($this->outbox()[0], 'headers'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($headers);
        self::assertIsString($headers['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $headers['id']);
    }

    public function test_the_row_names_no_php_class(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        $row = $this->outbox()[0];
        foreach (['App\\', 'App\\\\'] as $needle) {
            self::assertStringNotContainsString($needle, Sql::text($row, 'headers'));
            self::assertStringNotContainsString($needle, Sql::text($row, 'body'));
        }
    }

    public function test_a_row_of_the_outbox_is_not_yet_delivered(): void
    {
        $this->commands()->dispatch(new WriteNote($this->uuid(), 'hello'));

        self::assertSame('outbox', $this->outbox()[0]['queue_name']);
        self::assertNull($this->outbox()[0]['delivered_at']);
    }

    public function test_a_command_that_fails_after_the_event_was_published_leaves_no_row(): void
    {
        try {
            // The first domain event is published, and with it the integration event, before the second one fails.
            $this->commands()->dispatch(new WriteAndEditNote($this->uuid(), 'hello', NoteEdited::FAIL_IN_HANDLER));
            self::fail('The event handler should have failed.');
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame([], $this->outbox());
    }

    public function test_a_command_that_fails_in_its_handler_leaves_no_row(): void
    {
        try {
            $this->commands()->dispatch(new WriteNoteAndFail($this->uuid(), 'hello'));
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame([], $this->outbox());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function outbox(): array
    {
        return $this->connection()->fetchAllAssociative('SELECT * FROM shared.outbox ORDER BY id');
    }
}
