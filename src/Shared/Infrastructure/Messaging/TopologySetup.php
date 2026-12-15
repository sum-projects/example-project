<?php declare(strict_types=1);

namespace App\Shared\Infrastructure\Messaging;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransport;
use Throwable;

final readonly class TopologySetup
{
    /**
     * @param ServiceLocator<object> $transports
     */
    public function __construct(
        #[AutowireLocator('messenger.receiver', indexAttribute: 'alias')]
        private ServiceLocator $transports,
    ) {
    }

    /**
     * @return list<string>
     *
     * @throws RuntimeException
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
            } catch (Throwable $e) {
                $failures[] = \sprintf('%s (%s: %s)', $name, $e::class, $e->getMessage());
            }
        }

        if ([] !== $failures) {
            throw new RuntimeException(\sprintf('The broker topology could not be declared for: %s.', implode('; ', $failures)));
        }

        return $declared;
    }
}
