<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messaging;

use App\Shared\Infrastructure\Messaging\IntegrationEventMap;
use App\Shared\Infrastructure\Messaging\IntegrationEventSerializer;
use App\Shared\Infrastructure\Messaging\IntegrationEventTypes;
use App\Shared\Infrastructure\Messaging\MessageIdStamp;
use App\Shared\Infrastructure\Messaging\TraceContextStamp;
use App\Tests\Fixture\Event\FixtureIntegrationEvents;
use App\Tests\Fixture\Event\NoteStatsPublished;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\Event\UnregisteredEvent;
use App\Tests\Support\Wiring\RefusingEvent;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use TypeError;

final class IntegrationEventSerializerTest extends TestCase
{
    private IntegrationEventSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new IntegrationEventSerializer(new IntegrationEventTypes([new FixtureIntegrationEvents()]));
    }

    public function test_an_event_survives_the_trip_through_the_wire_format(): void
    {
        $event = new NoteStatsPublished('note-1', 3, 0.5, true, null);

        $decoded = $this->serializer->decode($this->encode(new Envelope($event)));

        self::assertEquals($event, $decoded->getMessage());
    }

    public function test_the_wire_format_names_the_event_and_carries_its_properties_as_a_json_object(): void
    {
        $encoded = $this->encode(new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello')));

        self::assertSame('tests.note_written.v1', $encoded['headers']['type']);
        self::assertSame('application/json', $encoded['headers']['Content-Type']);
        self::assertSame('{"id":"note-1","text":"hello"}', $encoded['body']);
    }

    public function test_the_id_and_the_trace_context_travel_as_headers(): void
    {
        $envelope = new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello'), [
            new MessageIdStamp('0194f3a0-0000-7000-8000-000000000000'),
            new TraceContextStamp('00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01', 'vendor=value'),
        ]);

        $encoded = $this->encode($envelope);

        self::assertSame('0194f3a0-0000-7000-8000-000000000000', $encoded['headers']['id']);
        self::assertSame('00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01', $encoded['headers']['traceparent']);
        self::assertSame('vendor=value', $encoded['headers']['tracestate']);
    }

    public function test_the_id_and_the_trace_context_are_read_back_from_the_headers(): void
    {
        $envelope = new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello'), [
            new MessageIdStamp('0194f3a0-0000-7000-8000-000000000000'),
            new TraceContextStamp('00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01'),
        ]);

        $decoded = $this->serializer->decode($this->encode($envelope));

        self::assertEquals(new MessageIdStamp('0194f3a0-0000-7000-8000-000000000000'), $decoded->last(MessageIdStamp::class));
        self::assertEquals(new TraceContextStamp('00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01'), $decoded->last(TraceContextStamp::class));
    }

    public function test_a_first_attempt_carries_no_retry_count(): void
    {
        $encoded = $this->encode(new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello')));

        self::assertArrayNotHasKey('retry-count', $encoded['headers']);
    }

    public function test_the_retry_count_header_maps_to_a_redelivery_stamp(): void
    {
        $encoded = $this->encode(new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello'), [new RedeliveryStamp(2)]));
        self::assertSame('2', $encoded['headers']['retry-count']);

        $decoded = $this->serializer->decode($encoded);

        self::assertSame(2, $decoded->last(RedeliveryStamp::class)?->getRetryCount());
    }

    public function test_no_php_class_name_appears_in_the_headers_or_the_body(): void
    {
        $envelope = new Envelope(new NoteWrittenIntegrationEvent('note-1', 'hello'), [
            new MessageIdStamp('0194f3a0-0000-7000-8000-000000000000'),
            new RedeliveryStamp(1),
        ]);

        $encoded = $this->encode($envelope);

        $everything = $encoded['body'].json_encode($encoded['headers'], \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('App\\', $everything);
        self::assertStringNotContainsString('App\\\\', $everything);
        self::assertStringNotContainsString('App\\\\', json_encode($encoded, \JSON_THROW_ON_ERROR));
    }

    public function test_a_property_the_event_does_not_know_is_ignored(): void
    {
        $decoded = $this->serializer->decode($this->received('tests.note_written.v1', '{"id":"note-1","text":"hello","added_later":42}'));

        self::assertEquals(new NoteWrittenIntegrationEvent('note-1', 'hello'), $decoded->getMessage());
    }

    public function test_an_integer_is_a_valid_float(): void
    {
        $decoded = $this->serializer->decode($this->received('tests.note_stats.v1', '{"id":"n","count":1,"ratio":1,"flag":false,"comment":"c"}'));

        self::assertEquals(new NoteStatsPublished('n', 1, 1.0, false, 'c'), $decoded->getMessage());
    }

    public function test_a_property_that_is_missing_is_a_decoding_failure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode($this->received('tests.note_written.v1', '{"id":"note-1"}'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function illTypedBodies(): iterable
    {
        yield 'a string given for an int' => ['{"id":"n","count":"1","ratio":0.5,"flag":true,"comment":null}'];
        yield 'a float given for an int' => ['{"id":"n","count":1.5,"ratio":0.5,"flag":true,"comment":null}'];
        yield 'a string given for a float' => ['{"id":"n","count":1,"ratio":"0.5","flag":true,"comment":null}'];
        yield 'an int given for a bool' => ['{"id":"n","count":1,"ratio":0.5,"flag":1,"comment":null}'];
        yield 'an int given for a string' => ['{"id":5,"count":1,"ratio":0.5,"flag":true,"comment":null}'];
        yield 'null given for a property that is not nullable' => ['{"id":null,"count":1,"ratio":0.5,"flag":true,"comment":null}'];
        yield 'an array given for a string' => ['{"id":"n","count":1,"ratio":0.5,"flag":true,"comment":["x"]}'];
    }

    #[DataProvider('illTypedBodies')]
    public function test_a_property_of_the_wrong_type_is_a_decoding_failure(string $body): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode($this->received('tests.note_stats.v1', $body));
    }

    public function test_a_type_nobody_registered_is_a_decoding_failure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode($this->received('tests.nobody_knows.v1', '{"id":"note-1","text":"hello"}'));
    }

    public function test_a_message_without_a_type_is_a_decoding_failure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode(['body' => '{"id":"note-1","text":"hello"}', 'headers' => []]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodiesThatAreNoObject(): iterable
    {
        yield 'a list' => ['["note-1","hello"]'];
        yield 'a string' => ['"hello"'];
        yield 'a number' => ['42'];
        yield 'null' => ['null'];
        yield 'broken json' => ['{"id":'];
        yield 'nothing' => [''];
    }

    #[DataProvider('bodiesThatAreNoObject')]
    public function test_a_body_that_is_not_a_json_object_is_a_decoding_failure(string $body): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode($this->received('tests.note_written.v1', $body));
    }

    public function test_an_object_that_is_no_registered_event_cannot_be_put_on_the_wire(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->encode(new Envelope(new UnregisteredEvent('note-1')));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function headersOfTheWrongType(): iterable
    {
        yield 'an integer type' => [['type' => 5]];
        yield 'a list as type' => [['type' => ['tests.note_written.v1']]];
        yield 'an integer id' => [['type' => 'tests.note_written.v1', 'id' => 7]];
        yield 'a list as traceparent' => [['type' => 'tests.note_written.v1', 'traceparent' => ['x']]];
        yield 'an integer as tracestate' => [['type' => 'tests.note_written.v1', 'traceparent' => '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01', 'tracestate' => 1]];
        yield 'a retry count that is no number' => [['type' => 'tests.note_written.v1', 'retry-count' => 'many']];
        yield 'a retry count that is a list' => [['type' => 'tests.note_written.v1', 'retry-count' => [1]]];
    }

    /**
     * @param array<string, mixed> $headers
     */
    #[DataProvider('headersOfTheWrongType')]
    public function test_a_header_of_the_wrong_type_is_a_decoding_failure(array $headers): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode(['body' => '{"id":"note-1","text":"hello"}', 'headers' => $headers]);
    }

    public function test_headers_that_are_no_map_are_a_decoding_failure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode(['body' => '{"id":"note-1","text":"hello"}', 'headers' => 'type']);
    }

    public function test_a_body_that_is_no_string_is_a_decoding_failure(): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode(['body' => 42, 'headers' => ['type' => 'tests.note_written.v1']]);
    }

    public function test_a_constructor_that_refuses_the_values_is_a_decoding_failure_with_the_cause_kept(): void
    {
        $serializer = new IntegrationEventSerializer(new IntegrationEventTypes([$this->mapOf('tests.refusing.v1', RefusingEvent::class)]));

        try {
            $serializer->decode(['body' => '{"id":""}', 'headers' => ['type' => 'tests.refusing.v1']]);
            self::fail('The message cannot be decoded.');
        } catch (MessageDecodingFailedException $failure) {
            self::assertInstanceOf(TypeError::class, $failure->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{NoteStatsPublished}>
     */
    public static function valuesThatHaveToSurvive(): iterable
    {
        yield 'null and a negative integer' => [new NoteStatsPublished('n', -5, 0.5, false, null)];
        yield 'the smallest integer' => [new NoteStatsPublished('n', \PHP_INT_MIN, 0.5, true, 'x')];
        yield 'the largest integer' => [new NoteStatsPublished('n', \PHP_INT_MAX, 0.5, true, 'x')];
        yield 'a very large float' => [new NoteStatsPublished('n', 1, 1.5e300, true, null)];
        yield 'a very small float' => [new NoteStatsPublished('n', 1, 1.0e-300, true, null)];
        yield 'a float with a zero fraction' => [new NoteStatsPublished('n', 1, 2.0, true, null)];
        yield 'a negative float with a zero fraction' => [new NoteStatsPublished('n', 1, -3.0, true, null)];
        yield 'zero' => [new NoteStatsPublished('n', 0, 0.0, false, '')];
        yield 'text that needs escaping' => [new NoteStatsPublished("quote \" slash / back \\ tab \t emoji \u{1F600}", 1, 0.25, true, "line\nbreak")];
    }

    #[DataProvider('valuesThatHaveToSurvive')]
    public function test_a_value_survives_the_round_trip_with_its_type_and_its_bits(NoteStatsPublished $event): void
    {
        $decoded = $this->serializer->decode($this->encode(new Envelope($event)))->getMessage();

        self::assertInstanceOf(NoteStatsPublished::class, $decoded);
        self::assertSame($event->id, $decoded->id);
        self::assertSame($event->count, $decoded->count);
        self::assertSame($event->ratio, $decoded->ratio);
        self::assertSame($event->flag, $decoded->flag);
        self::assertSame($event->comment, $decoded->comment);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function infiniteFloats(): iterable
    {
        yield 'positive infinity' => ['{"id":"n","count":1,"ratio":1e999,"flag":true,"comment":null}'];
        yield 'negative infinity' => ['{"id":"n","count":1,"ratio":-1e999,"flag":true,"comment":null}'];
    }

    #[DataProvider('infiniteFloats')]
    public function test_an_infinite_float_in_a_received_body_is_a_decoding_failure(string $body): void
    {
        $this->expectException(MessageDecodingFailedException::class);

        $this->serializer->decode($this->received('tests.note_stats.v1', $body));
    }

    public function test_a_float_with_a_zero_fraction_is_written_with_its_fraction(): void
    {
        $encoded = $this->encode(new Envelope(new NoteStatsPublished('n', 1, 2.0, true, null)));

        self::assertStringContainsString('"ratio":2.0', $encoded['body']);
    }

    public function test_negative_zero_keeps_its_sign(): void
    {
        $decoded = $this->serializer->decode($this->encode(new Envelope(new NoteStatsPublished('n', 1, -0.0, true, null))))->getMessage();

        self::assertInstanceOf(NoteStatsPublished::class, $decoded);
        self::assertSame(-\INF, fdiv(1, $decoded->ratio));
    }

    public function test_an_undecodable_message_goes_back_as_it_came_in(): void
    {
        $original = ['body' => '{"id":"marker"', 'headers' => ['type' => 'tests.nobody_knows.v1', 'x-other' => 'kept']];
        $failure = new MessageDecodingFailedException('It cannot be decoded.', 0, null, $original);

        $encoded = $this->serializer->encode(new Envelope($failure));

        self::assertSame($original, $encoded);
    }

    /**
     * @param non-empty-string $name
     * @param class-string     $class
     */
    private function mapOf(string $name, string $class): IntegrationEventMap
    {
        return new readonly class($name, $class) implements IntegrationEventMap {
            /**
             * @param non-empty-string $name
             * @param class-string     $class
             */
            public function __construct(private string $name, private string $class)
            {
            }

            #[Override]
            public function events(): array
            {
                return [$this->name => $this->class];
            }
        };
    }

    /**
     * @return array{body: string, headers: array<string, string>}
     */
    private function encode(Envelope $envelope): array
    {
        $encoded = $this->serializer->encode($envelope);
        self::assertArrayHasKey('headers', $encoded);

        return ['body' => $encoded['body'], 'headers' => $encoded['headers']];
    }

    /**
     * @return array{body: string, headers: array<string, string>}
     */
    private function received(string $type, string $body): array
    {
        return ['body' => $body, 'headers' => ['type' => $type]];
    }
}
