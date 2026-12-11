<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http\Response;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::VIEW)]
final readonly class RenderControllerResultAsJson
{
    public function __construct(private JsonReplyRenderer $renderer)
    {
    }

    public function __invoke(ViewEvent $event): void
    {
        $result = $event->getControllerResult();
        if (!\is_object($result)) {
            return;
        }

        $event->setResponse($this->renderer->render($result instanceof JsonReply ? $result : JsonReply::ok($result)));
    }
}
