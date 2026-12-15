<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use LogicException;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

final readonly class IntegrationEventTypesWarmer implements CacheWarmerInterface
{
    /**
     * @param array<string, list<class-string>> $consumedEvents
     * @param array<string, list<string>>       $bindings
     */
    public function __construct(
        private IntegrationEventTypes $types,
        private IntegrationEventShape $shape = new IntegrationEventShape(),
        #[Autowire(param: 'shared.consumed_events')]
        private array $consumedEvents = [],
        #[Autowire(param: 'shared.transport_bindings')]
        private array $bindings = [],
    ) {
    }

    #[Override]
    public function isOptional(): bool
    {
        return false;
    }

    #[Override]
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        foreach ($this->types->names() as $name) {
            $class = $this->types->classOf($name);
            if (!class_exists($class)) {
                throw new LogicException(\sprintf('The integration event "%s" is registered for %s, which does not exist.', $name, $class));
            }

            try {
                $this->shape->parametersOf($class);
            } catch (LogicException $e) {
                throw new LogicException(\sprintf('The integration event "%s" cannot cross the wire: %s', $name, $e->getMessage()), 0, $e);
            }
        }

        $this->checkBindings();

        return [];
    }

    private function checkBindings(): void
    {
        foreach ($this->bindings as $transport => $keys) {
            foreach ($keys as $key) {
                if (str_contains($key, '*') || str_contains($key, '#')) {
                    throw new LogicException(\sprintf('The transport "%s" binds its queue to the pattern "%s". A module binds exact event names (I6).', $transport, $key));
                }

                if (!$this->types->hasName($key)) {
                    throw new LogicException(\sprintf('The transport "%s" binds its queue to "%s", which is not the name of a registered integration event.', $transport, $key));
                }

                $this->checkOwnership($transport, $key);
            }
        }

        foreach ($this->consumedEvents as $transport => $classes) {
            foreach ($classes as $class) {
                if (!$this->types->knows($class)) {
                    throw new LogicException(\sprintf('A handler of the transport "%s" takes %s, which no IntegrationEventMap registers.', $transport, $class));
                }

                $name = $this->types->nameOf($class);
                if (!\in_array($name, $this->bindings[$transport] ?? [], true)) {
                    throw new LogicException(\sprintf('A handler of the transport "%s" takes "%s", but the queue of that transport is not bound to it: add "%s" to the binding_keys of framework.messenger.transports.%s.', $transport, $name, $name, $transport));
                }
            }
        }
    }

    private function checkOwnership(string $transport, string $name): void
    {
        $class = $this->types->classOf($name);
        $segments = explode('\\', $class);
        $owner = $segments[1] ?? '';
        $consumer = str_replace('_', '', ucwords($transport, '_'));

        if ($owner === $consumer || ('Contracts' === ($segments[2] ?? null) && 'Event' === ($segments[3] ?? null))) {
            return;
        }

        throw new LogicException(\sprintf('The transport "%s" binds its queue to "%s", the private message %s of module %s. Only that module hears it (I8).', $transport, $name, $class, $owner));
    }
}
