<?php declare(strict_types=1);

namespace App\Delivery\Api\ProblemDetails;

use App\Shared\UserInterface\Http\Response\JsonReply;
use App\Shared\UserInterface\Http\Response\JsonReplyRenderer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

#[AsEventListener(event: KernelEvents::EXCEPTION, priority: self::AFTER_THE_FRAMEWORK_LOGS_BEFORE_IT_RENDERS)]
final readonly class ProblemDetailsListener
{
    public const string VIOLATION_PROPERTIES = '_violation_properties';

    private const int AFTER_THE_FRAMEWORK_LOGS_BEFORE_IT_RENDERS = -64;
    private const string PATH_PREFIX = '/api/';

    public function __construct(
        private ProblemFactory $problems,
        private JsonReplyRenderer $renderer,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), self::PATH_PREFIX)) {
            return;
        }

        $throwable = $event->getThrowable();
        $problem = $this->problems->create($throwable, $request->getPathInfo(), self::violationPropertiesDeclaredBy($request));
        $event->setResponse($this->renderer->render(JsonReply::problem($problem, $problem->status, self::headersOf($throwable))));
    }

    /**
     * @return array<string, string>
     */
    private static function headersOf(Throwable $throwable): array
    {
        $headers = [];
        foreach ($throwable instanceof HttpExceptionInterface ? $throwable->getHeaders() : [] as $name => $value) {
            if (\is_string($name)) {
                $headers[$name] = self::headerValue($value);
            }
        }

        return $headers;
    }

    private static function headerValue(mixed $value): string
    {
        $values = \is_array($value) ? $value : [$value];

        return implode(', ', array_map(
            static fn (mixed $one): string => \is_scalar($one) ? (string) $one : '',
            $values,
        ));
    }

    /**
     * @return array<string, string>
     */
    private static function violationPropertiesDeclaredBy(Request $request): array
    {
        $declared = $request->attributes->get(self::VIOLATION_PROPERTIES);
        $requestNameByProperty = [];
        foreach (\is_array($declared) ? $declared : [] as $property => $requestName) {
            if (\is_string($property) && \is_string($requestName)) {
                $requestNameByProperty[$property] = $requestName;
            }
        }

        return $requestNameByProperty;
    }
}
