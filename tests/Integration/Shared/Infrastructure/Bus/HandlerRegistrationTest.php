<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Shared\Infrastructure\Bus\DependencyInjection\BusWiring;
use App\Tests\Fixture\Command\WriteNoteHandler;
use App\Tests\Fixture\Consumer\AcknowledgeWrittenNote;
use App\Tests\Fixture\Event\NoteWrittenIntegrationEvent;
use App\Tests\Fixture\EventHandler\AuditNoteWritten;
use App\Tests\Fixture\Query\FindNoteHandler;
use App\Tests\Support\Wiring\DuplicateFindNoteHandler;
use App\Tests\Support\Wiring\DuplicateWriteNoteHandler;
use App\Tests\Support\Wiring\SecondNoteWrittenHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * The compiler pass that joins a handler to a bus, run on a container of its own: a container
 * that fails to build cannot be a test of the application's.
 */
final class HandlerRegistrationTest extends TestCase
{
    public function test_two_handlers_for_the_same_command_make_the_container_fail_to_build(): void
    {
        $container = $this->containerWith(
            ['fixture.write_note' => WriteNoteHandler::class, 'duplicate.write_note' => DuplicateWriteNoteHandler::class],
            'command.bus',
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('is handled twice on command.bus');

        new BusWiring()->process($container);
    }

    public function test_two_handlers_for_the_same_query_make_the_container_fail_to_build(): void
    {
        $container = $this->containerWith(
            ['fixture.find_note' => FindNoteHandler::class, 'duplicate.find_note' => DuplicateFindNoteHandler::class],
            'query.bus',
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('is handled twice on query.bus');

        new BusWiring()->process($container);
    }

    public function test_the_failure_names_both_handlers(): void
    {
        $container = $this->containerWith(
            ['fixture.write_note' => WriteNoteHandler::class, 'duplicate.write_note' => DuplicateWriteNoteHandler::class],
            'command.bus',
        );

        try {
            new BusWiring()->process($container);
            self::fail('The container should not build.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('fixture.write_note', $exception->getMessage());
            self::assertStringContainsString('duplicate.write_note', $exception->getMessage());
        }
    }

    public function test_one_handler_for_each_command_is_accepted(): void
    {
        $container = $this->containerWith(['fixture.write_note' => WriteNoteHandler::class], 'command.bus');

        new BusWiring()->process($container);

        self::assertSame([['bus' => 'command.bus']], $container->getDefinition('fixture.write_note')->getTag('messenger.message_handler'));
    }

    public function test_a_handler_of_an_integration_event_whose_module_transport_is_not_declared_fails_the_build_and_names_the_transport(): void
    {
        $container = $this->containerWith(['fixture.consumer' => AcknowledgeWrittenNote::class], 'event.bus');

        try {
            new BusWiring()->process($container);
            self::fail('The container should not build.');
        } catch (\LogicException $failure) {
            self::assertStringContainsString('"tests"', $failure->getMessage());
            self::assertStringContainsString('fixture.consumer', $failure->getMessage());
            self::assertStringContainsString('framework.messenger.transports.tests', $failure->getMessage());
        }
    }

    public function test_a_handler_of_an_integration_event_hears_the_transport_of_its_module_when_it_is_declared(): void
    {
        $container = $this->containerWith(['fixture.consumer' => AcknowledgeWrittenNote::class], 'event.bus');
        $container->setDefinition('messenger.transport.tests', new Definition(\stdClass::class));

        new BusWiring()->process($container);

        self::assertSame([['bus' => 'event.bus', 'from_transport' => 'tests']], $container->getDefinition('fixture.consumer')->getTag('messenger.message_handler'));
    }

    public function test_a_handler_of_a_domain_event_needs_no_transport(): void
    {
        $container = $this->containerWith(['fixture.audit' => AuditNoteWritten::class], 'event.bus');

        new BusWiring()->process($container);

        self::assertSame([['bus' => 'event.bus']], $container->getDefinition('fixture.audit')->getTag('messenger.message_handler'));
    }

    public function test_the_pass_hands_the_warmer_what_the_handlers_take_and_what_the_queues_are_bound_to(): void
    {
        $container = $this->containerWith(['fixture.consumer' => AcknowledgeWrittenNote::class], 'event.bus');
        $container->setDefinition('messenger.transport.tests', new Definition(\stdClass::class))
            ->setArguments(['amqp://broker', ['queues' => ['crm.tests' => ['binding_keys' => ['tests.note_written.v1', 'tests.note_stats.v1']]]]])
            ->addTag('messenger.receiver', ['alias' => 'tests']);
        $container->setDefinition('messenger.transport.events', new Definition(\stdClass::class))
            ->setArguments(['amqp://broker', ['queues' => []]])
            ->addTag('messenger.receiver', ['alias' => 'events']);

        new BusWiring()->process($container);

        self::assertSame(['tests' => [NoteWrittenIntegrationEvent::class]], $container->getParameter('shared.consumed_events'));
        self::assertSame(['tests' => ['tests.note_written.v1', 'tests.note_stats.v1']], $container->getParameter('shared.transport_bindings'));
    }

    public function test_several_handlers_for_the_same_domain_event_are_accepted(): void
    {
        $container = $this->containerWith(
            ['fixture.audit' => AuditNoteWritten::class, 'second.audit' => SecondNoteWrittenHandler::class],
            'event.bus',
        );

        new BusWiring()->process($container);

        self::assertCount(1, $container->getDefinition('fixture.audit')->getTag('messenger.message_handler'));
        self::assertCount(1, $container->getDefinition('second.audit')->getTag('messenger.message_handler'));
    }

    /**
     * @param array<string, class-string> $handlers service id => class
     */
    private function containerWith(array $handlers, string $bus): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach ($handlers as $id => $class) {
            $container->setDefinition($id, new Definition($class))->addTag('shared.bus_handler', ['bus' => $bus]);
        }

        return $container;
    }
}
