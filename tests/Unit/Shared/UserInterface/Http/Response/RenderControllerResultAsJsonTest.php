<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\UserInterface\Http\Response;

use App\Shared\UserInterface\Http\Response\JsonReply;
use App\Shared\UserInterface\Http\Response\RenderControllerResultAsJson;
use App\Tests\Support\JsonReplies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RenderControllerResultAsJsonTest extends TestCase
{
    public function test_a_plain_object_becomes_a_200_json_response(): void
    {
        $body = new class {
            public string $id = 'a';
        };

        $event = $this->handle($body);

        self::assertSame(200, $event->getResponse()?->getStatusCode());
        self::assertSame('{"id":"a"}', $event->getResponse()->getContent());
        self::assertSame('application/json', $event->getResponse()->headers->get('Content-Type'));
    }

    public function test_a_json_reply_is_rendered_as_it_is(): void
    {
        $event = $this->handle(JsonReply::created(new stdClass(), '/leads/1'));

        self::assertSame(201, $event->getResponse()?->getStatusCode());
        self::assertSame('/leads/1', $event->getResponse()->headers->get('Location'));
    }

    #[DataProvider('nonObjectResults')]
    public function test_a_result_that_is_not_an_object_is_left_alone(mixed $result): void
    {
        $event = $this->handle($result);

        self::assertNull($event->getResponse());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonObjectResults(): iterable
    {
        yield 'null' => [null];
        yield 'array' => [['a' => 1]];
        yield 'string' => ['text'];
    }

    private function handle(mixed $result): ViewEvent
    {
        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ViewEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST, $result);

        new RenderControllerResultAsJson(JsonReplies::renderer())($event);

        return $event;
    }
}
