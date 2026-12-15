<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\DependencyInjection;

use App\Shared\Application\CommandHandler;
use App\Shared\Application\EventHandler;
use App\Shared\Application\QueryHandler;
use App\Shared\Domain\DomainEvent;
use App\Shared\Infrastructure\Bus\UniqueIndexFailures;
use App\Shared\Infrastructure\Messaging\Transports;
use LogicException;
use Override;
use ReflectionNamedType;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class BusWiring implements CompilerPassInterface
{
    private const string TAG = 'shared.bus_handler';
    private const string MESSENGER_TAG = 'messenger.message_handler';

    private const array BUSES = [
        CommandHandler::class => 'command.bus',
        QueryHandler::class => 'query.bus',
        EventHandler::class => 'event.bus',
    ];

    public static function register(ContainerBuilder $container): void
    {
        foreach (self::BUSES as $marker => $bus) {
            $container->registerForAutoconfiguration($marker)->addTag(self::TAG, ['bus' => $bus]);
        }

        $container->registerForAutoconfiguration(UniqueIndexFailures::class)->addTag('shared.unique_index_failures');

        $container->addCompilerPass(new self(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $handlerOf = [];
        $consumed = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $definition = $container->getDefinition($id);
            if ($definition->isAbstract()) {
                continue;
            }

            $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $id);
            \assert(\is_string($class));
            $message = $this->messageOf($container, $id, $class);

            foreach ($tags as $tag) {
                $bus = \is_array($tag) ? ($tag['bus'] ?? null) : null;
                if (!\is_string($bus)) {
                    throw new LogicException(\sprintf('The tag "%s" of "%s" names no bus.', self::TAG, $id));
                }

                $attributes = ['bus' => $bus];

                if (self::BUSES[EventHandler::class] !== $bus) {
                    if (isset($handlerOf[$bus][$message])) {
                        throw new LogicException(\sprintf('%s is handled twice on %s, by "%s" and by "%s"; a command or a query has exactly one handler.', $message, $bus, $handlerOf[$bus][$message], $id));
                    }

                    $handlerOf[$bus][$message] = $id;
                }

                if (self::BUSES[EventHandler::class] === $bus && !is_a($message, DomainEvent::class, true)) {
                    $transport = $this->transportOf($id, $class);
                    if (!$container->hasDefinition('messenger.transport.'.$transport)) {
                        throw new LogicException(\sprintf('The handler "%s" of %s hears the transport "%s", which is not declared. Declare it as framework.messenger.transports.%s in src/%s/config/packages/messenger.yaml (queue crm.%s, bound to the names of the events it handles).', $id, $message, $transport, $transport, explode('\\', $class)[1], $transport));
                    }

                    $attributes['from_transport'] = $transport;
                    $consumed[$transport][$message] = $message;
                }

                $definition->addTag(self::MESSENGER_TAG, $attributes);
            }
        }

        $container->setParameter('shared.consumed_events', array_map(array_values(...), $consumed));
        $container->setParameter('shared.transport_bindings', $this->bindingKeysOfModuleTransports($container));
    }

    /**
     * @return array<string, list<string>>
     */
    private function bindingKeysOfModuleTransports(ContainerBuilder $container): array
    {
        $bindings = [];
        foreach ($container->findTaggedServiceIds('messenger.receiver') as $id => $tags) {
            $name = \is_array($tags[0] ?? null) ? ($tags[0]['alias'] ?? null) : null;
            if (!\is_string($name) || \in_array($name, [Transports::OUTBOX, Transports::EVENTS, Transports::FAILED], true)) {
                continue;
            }

            $options = $container->getDefinition($id)->getArgument(1);
            $queues = \is_array($options) && \is_array($options['queues'] ?? null) ? $options['queues'] : [];

            $keys = [];
            foreach ($queues as $queue) {
                foreach (\is_array($queue) && \is_array($queue['binding_keys'] ?? null) ? $queue['binding_keys'] : [] as $key) {
                    if (\is_string($key)) {
                        $keys[] = $key;
                    }
                }
            }

            $bindings[$name] = $keys;
        }

        return $bindings;
    }

    /**
     * @return class-string
     */
    private function messageOf(ContainerBuilder $container, string $id, string $class): string
    {
        $reflection = $container->getReflectionClass($class);
        if (null === $reflection || !$reflection->hasMethod('__invoke')) {
            throw new LogicException(\sprintf('The handler "%s" must be invokable: a message handler class has an __invoke() method.', $id));
        }

        $parameters = $reflection->getMethod('__invoke')->getParameters();
        $type = 1 === \count($parameters) ? $parameters[0]->getType() : null;
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            throw new LogicException(\sprintf('The handler "%s" must take its message as the only argument of __invoke(), typed with the message class.', $id));
        }

        /** @var class-string $message */
        $message = $type->getName();

        return $message;
    }

    private function transportOf(string $id, string $class): string
    {
        $segments = explode('\\', $class);
        if (\count($segments) < 3 || 'App' !== $segments[0]) {
            throw new LogicException(\sprintf('The handler "%s" of an integration event must live in a module of App\\, whose name is the name of its queue.', $id));
        }

        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $segments[1]));
    }
}
