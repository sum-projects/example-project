<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Messaging;

use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Fixture\Query\FindNote;
use App\Tests\Fixture\Query\NoteView;
use App\Tests\Support\MessagingTestCase;
use App\Tests\Support\Sql;

final class UndecodableMessageTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        $this->startMessagingTest();
    }

    public function test_a_message_of_an_unknown_type_leaves_exactly_one_row_in_the_failed_transport(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"x","text":"y"}', ['type' => 'tests.nobody_knows.v1']);

        $this->consume('tests', 1);

        self::assertCount(1, $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_a_message_with_a_missing_property_leaves_exactly_one_row_in_the_failed_transport(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"x"}', ['type' => 'tests.note_written.v1']);

        $this->consume('tests', 1);

        self::assertCount(1, $this->failedRows());
        self::assertTrue($this->broker()->isEmpty(self::QUEUE));
    }

    public function test_the_failed_row_keeps_the_raw_body_and_the_headers_of_the_message(): void
    {
        $this->broker()->publish('tests.note_written.v1', '{"id":"raw-marker-4711"}', ['type' => 'tests.note_written.v1', 'x-origin' => 'header-marker-4711']);

        $this->consume('tests', 1);

        $body = Sql::text($this->failedRows()[0], 'body');
        self::assertStringContainsString('raw-marker-4711', $body);
        self::assertStringContainsString('header-marker-4711', $body);
    }

    public function test_a_message_with_a_type_header_that_is_no_string_leaves_one_row_and_the_worker_goes_on(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->broker()->publish('tests.note_written.v1', '{"id":"x","text":"y"}', ['type' => 5]);
        $this->broker()->publish('tests.note_written.v1', json_encode(['id' => $id, 'text' => 'hello'], \JSON_THROW_ON_ERROR), ['type' => 'tests.note_written.v1']);

        $this->consume('tests', 2, 20);

        self::assertCount(1, $this->failedRows());
        self::assertTrue($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
    }

    public function test_the_worker_goes_on_with_the_next_message_after_one_that_cannot_be_decoded(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new WriteNote($id, 'hello'));
        $this->broker()->publish('tests.note_written.v1', '{"id":"x"}', ['type' => 'tests.note_written.v1']);
        $this->broker()->publish('tests.note_written.v1', json_encode(['id' => $id, 'text' => 'hello'], \JSON_THROW_ON_ERROR), ['type' => 'tests.note_written.v1']);

        $this->consume('tests', 2, 20);

        self::assertTrue($this->queries()->ask(new FindNote($id), NoteView::class)->acknowledged);
        self::assertCount(1, $this->failedRows());
    }
}
