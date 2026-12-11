<?php declare(strict_types=1);

namespace App\Delivery\Api;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers every error under /api/ as problem details (ADR 0022). The priority puts it after the
 * framework has logged the exception (0) and before it renders its own page (-128): a response
 * stops the propagation.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
final readonly class ProblemDetailsListener
{
    /**
     * The route declares, as this default, the name in the request of each property of its command
     * or query that a violation may name differently: ['estimatedValueAmount' => 'estimatedValue.amount'].
     */
    public const string VIOLATION_PROPERTIES = '_violation_properties';

    private const string PATH_PREFIX = '/api/';

    public function __construct(private ProblemFactory $problems)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), self::PATH_PREFIX)) {
            return;
        }

        $throwable = $event->getThrowable();
        $declared = $request->attributes->get(self::VIOLATION_PROPERTIES);
        $names = [];
        foreach (\is_array($declared) ? $declared : [] as $property => $name) {
            if (\is_string($property) && \is_string($name)) {
                $names[$property] = $name;
            }
        }

        $problem = $this->problems->create($throwable, $request->getPathInfo(), $names);

        $headers = $throwable instanceof HttpExceptionInterface ? $throwable->getHeaders() : [];
        $headers['Content-Type'] = 'application/problem+json';

        // The path and a message may hold bytes that are not UTF-8: they are substituted, not fatal.
        $json = json_encode($problem->toArray(), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);

        $event->setResponse(new Response($json, $problem->status, $headers));
    }
}
