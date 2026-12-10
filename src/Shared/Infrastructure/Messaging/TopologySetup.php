<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransport;

/**
 * Declares what the broker has to hold: the exchanges, and every queue with its bindings. Only
 * the AMQP transports are set up. The tables of the Doctrine transports come from migrations
 * and no transport creates its own, so those are left alone.
 *
 * Declaring is repeatable as long as a declaration does not change; the broker refuses a
 * redeclaration with other arguments, and that refusal is the signal that it did.
 */
final readonly class TopologySetup
{
    /**
     * @param ServiceLocator<object> $transports every configured transport, by its name
     */
    public function __construct(
        #[AutowireLocator('messenger.receiver', indexAttribute: 'alias')]
        private ServiceLocator $transports,
    ) {
    }

    /**
     * Every transport is tried, so that one refused declaration does not hide another.
     *
     * @return list<string> the names of the transports that were set up
     *
     * @throws \RuntimeException naming each transport that could not be set up, after all were tried
     */
    public function setUp(): array
    {
        $declared = [];
        $failures = [];

        foreach (array_keys($this->transports->getProvidedServices()) as $name) {
            try {
                $transport = $this->transports->get($name);
                if (!$transport instanceof AmqpTransport) {
                    continue;
                }

                $transport->setup();
                $declared[] = $name;
            } catch (\Throwable $e) {
                $failures[] = \sprintf('%s (%s: %s)', $name, $e::class, $e->getMessage());
            }
        }

        if ([] !== $failures) {
            throw new \RuntimeException(\sprintf('The broker topology could not be declared for: %s.', implode('; ', $failures)));
        }

        return $declared;
    }
}
