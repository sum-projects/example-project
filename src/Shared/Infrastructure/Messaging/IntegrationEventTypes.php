<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The registry of every integration event of the application: the one place that ties a stable
 * name on the wire to a class. It is built from the maps of all modules and refuses a name that
 * breaks the convention, and a name or a class that two entries claim.
 */
final readonly class IntegrationEventTypes
{
    private const string NAME_PATTERN = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.v[1-9][0-9]*$/D';

    /** @var array<string, class-string> */
    private array $classByName;

    /** @var array<class-string, non-empty-string> */
    private array $nameByClass;

    /**
     * @param iterable<IntegrationEventMap> $maps
     */
    public function __construct(#[AutowireIterator('shared.integration_event_map')] iterable $maps)
    {
        $classByName = [];
        $nameByClass = [];

        foreach ($maps as $map) {
            foreach ($map->events() as $name => $class) {
                if (1 !== preg_match(self::NAME_PATTERN, $name)) {
                    throw new \InvalidArgumentException(\sprintf('"%s" is not a valid integration event name; expected <module>.<event>.v<version> in lower-case snake case (event of %s, registered by %s).', $name, $class, $map::class));
                }

                if (isset($classByName[$name])) {
                    throw new \InvalidArgumentException(\sprintf('The integration event name "%s" is registered twice: for %s and for %s.', $name, $classByName[$name], $class));
                }

                if (isset($nameByClass[$class])) {
                    throw new \InvalidArgumentException(\sprintf('%s is registered under two names: "%s" and "%s".', $class, $nameByClass[$class], $name));
                }

                $classByName[$name] = $class;
                $nameByClass[$class] = $name;
            }
        }

        $this->classByName = $classByName;
        $this->nameByClass = $nameByClass;
    }

    public function knows(string $class): bool
    {
        return isset($this->nameByClass[$class]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->classByName);
    }

    public function hasName(string $name): bool
    {
        return isset($this->classByName[$name]);
    }

    /**
     * @return non-empty-string
     */
    public function nameOf(string $class): string
    {
        return $this->nameByClass[$class] ?? throw new \InvalidArgumentException(\sprintf('%s is not a registered integration event.', $class));
    }

    /**
     * @return class-string
     */
    public function classOf(string $name): string
    {
        return $this->classByName[$name] ?? throw new \InvalidArgumentException(\sprintf('"%s" is not a registered integration event name.', $name));
    }
}
