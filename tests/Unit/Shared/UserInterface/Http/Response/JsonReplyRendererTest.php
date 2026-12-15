<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\UserInterface\Http\Response;

use App\Shared\UserInterface\Http\Response\JsonReply;
use App\Tests\Support\JsonReplies;
use JsonSerializable;
use PHPUnit\Framework\TestCase;
use stdClass;

final class JsonReplyRendererTest extends TestCase
{
    public function test_the_response_takes_status_and_headers_from_the_reply(): void
    {
        $response = JsonReplies::renderer()->render(JsonReply::created(new stdClass(), '/leads/1'));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/leads/1', $response->headers->get('Location'));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
    }

    public function test_a_problem_response_is_problem_json(): void
    {
        $response = JsonReplies::renderer()->render(JsonReply::problem(new stdClass(), 404));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function test_a_no_content_response_has_an_empty_body(): void
    {
        $response = JsonReplies::renderer()->render(JsonReply::noContent());

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function test_null_properties_are_written(): void
    {
        $body = new class {
            public ?string $name = null;
        };

        self::assertSame('{"name":null}', $this->render($body));
    }

    public function test_nested_objects_and_lists_are_written(): void
    {
        $body = new class {
            public object $owner;

            /** @var list<int> */
            public array $tags = [1, 2];

            public function __construct()
            {
                $this->owner = new class {
                    public string $id = 'a';
                };
            }
        };

        self::assertSame('{"owner":{"id":"a"},"tags":[1,2]}', $this->render($body));
    }

    public function test_slashes_are_not_escaped(): void
    {
        $body = new class {
            public string $url = 'https://example.com/a/b';
        };

        self::assertSame('{"url":"https://example.com/a/b"}', $this->render($body));
    }

    public function test_unicode_is_not_escaped(): void
    {
        $body = new class {
            public string $name = 'Zażółć gęślą jaźń';
        };

        self::assertSame('{"name":"Zażółć gęślą jaźń"}', $this->render($body));
    }

    public function test_zero_fractions_are_preserved(): void
    {
        $body = new class {
            public float $amount = 10.0;
        };

        self::assertSame('{"amount":10.0}', $this->render($body));
    }

    public function test_invalid_utf8_is_substituted(): void
    {
        $body = new class {
            public string $name = "bad\xB1byte";
        };

        self::assertSame("{\"name\":\"bad\u{FFFD}byte\"}", $this->render($body));
    }

    public function test_a_json_serializable_body_renders_its_own_shape(): void
    {
        $body = new class implements JsonSerializable {
            /**
             * @return array<string, bool>
             */
            public function jsonSerialize(): array
            {
                return ['custom' => true];
            }
        };

        self::assertSame('{"custom":true}', $this->render($body));
    }

    private function render(object $body): string
    {
        return (string) JsonReplies::renderer()->render(JsonReply::ok($body))->getContent();
    }
}
