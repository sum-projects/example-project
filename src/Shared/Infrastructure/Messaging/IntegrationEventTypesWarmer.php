<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

/**
 * Checks the integration events of the whole application when the cache is warmed, so that a
 * mistake stops `cache:warmup` and the first boot of a new container, not the first event that
 * happens to be published or consumed. The registry checks the names when it is constructed;
 * injecting it is what runs that check. Here the classes are looked up, and each has to have a
 * shape that the wire format can carry in both directions.
 */
final readonly class IntegrationEventTypesWarmer implements CacheWarmerInterface
{
    public function __construct(
        private IntegrationEventTypes $types,
        private IntegrationEventShape $shape = new IntegrationEventShape(),
        /** @var array<string, list<class-string>> the integration events the handlers of each module transport take */
        #[Autowire(param: 'shared.consumed_events')]
        private array $consumedEvents = [],
        /** @var array<string, list<string>> the exact names each module transport binds its queues to */
        #[Autowire(param: 'shared.transport_bindings')]
        private array $bindings = [],
    ) {
    }

    #[\Override]
    public function isOptional(): bool
    {
        return false;
    }

    #[\Override]
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        foreach ($this->types->names() as $name) {
            $class = $this->types->classOf($name);
            if (!class_exists($class)) {
                throw new \LogicException(\sprintf('The integration event "%s" is registered for %s, which does not exist.', $name, $class));
            }

            try {
                $this->shape->parametersOf($class);
            } catch (\LogicException $e) {
                throw new \LogicException(\sprintf('The integration event "%s" cannot cross the wire: %s', $name, $e->getMessage()), 0, $e);
            }
        }

        $this->checkBindings();

        return [];
    }

    /**
     * A queue receives only what is bound to it, and a handler hears only its module's queue. An
     * event that a handler takes but its queue is not bound to is never delivered, and nothing
     * says so; a binding that names no event, or catches several by a pattern, delivers messages
     * the module cannot read (I6).
     */
    private function checkBindings(): void
    {
        foreach ($this->bindings as $transport => $keys) {
            foreach ($keys as $key) {
                if (str_contains($key, '*') || str_contains($key, '#')) {
                    throw new \LogicException(\sprintf('The transport "%s" binds its queue to the pattern "%s". A module binds exact event names (I6).', $transport, $key));
                }

                if (!$this->types->hasName($key)) {
                    throw new \LogicException(\sprintf('The transport "%s" binds its queue to "%s", which is not the name of a registered integration event.', $transport, $key));
                }
            }
        }

        foreach ($this->consumedEvents as $transport => $classes) {
            foreach ($classes as $class) {
                if (!$this->types->knows($class)) {
                    throw new \LogicException(\sprintf('A handler of the transport "%s" takes %s, which no IntegrationEventMap registers.', $transport, $class));
                }

                $name = $this->types->nameOf($class);
                if (!\in_array($name, $this->bindings[$transport] ?? [], true)) {
                    throw new \LogicException(\sprintf('A handler of the transport "%s" takes "%s", but the queue of that transport is not bound to it: add "%s" to the binding_keys of framework.messenger.transports.%s.', $transport, $name, $name, $transport));
                }
            }
        }
    }
}
