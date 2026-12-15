<?php declare(strict_types=1);

namespace App\Tests\Unit\Shared\UserInterface\Http\Response;

use App\Shared\UserInterface\Http\Response\JsonReply;
use PHPUnit\Framework\TestCase;
use stdClass;

final class JsonReplyTest extends TestCase
{
    public function test_an_ok_reply_is_json_with_status_200(): void
    {
        $body = new stdClass();

        $reply = JsonReply::ok($body);

        self::assertSame($body, $reply->body);
        self::assertSame(200, $reply->status);
        self::assertSame(['Content-Type' => 'application/json'], $reply->headers);
    }

    public function test_a_created_reply_carries_the_location(): void
    {
        $reply = JsonReply::created(new stdClass(), '/leads/1');

        self::assertSame(201, $reply->status);
        self::assertSame(['Content-Type' => 'application/json', 'Location' => '/leads/1'], $reply->headers);
    }

    public function test_an_accepted_reply_is_json_with_status_202(): void
    {
        $reply = JsonReply::accepted(new stdClass());

        self::assertSame(202, $reply->status);
        self::assertSame(['Content-Type' => 'application/json'], $reply->headers);
    }

    public function test_a_no_content_reply_has_no_body_and_no_content_type(): void
    {
        $reply = JsonReply::noContent();

        self::assertNull($reply->body);
        self::assertSame(204, $reply->status);
        self::assertSame([], $reply->headers);
    }

    public function test_a_reply_with_status_is_json_with_that_status(): void
    {
        $reply = JsonReply::withStatus(new stdClass(), 207);

        self::assertSame(207, $reply->status);
        self::assertSame(['Content-Type' => 'application/json'], $reply->headers);
    }

    public function test_a_problem_reply_is_problem_json(): void
    {
        $problem = new stdClass();

        $reply = JsonReply::problem($problem, 422);

        self::assertSame($problem, $reply->body);
        self::assertSame(422, $reply->status);
        self::assertSame(['Content-Type' => 'application/problem+json'], $reply->headers);
    }

    public function test_a_problem_reply_adds_the_given_headers(): void
    {
        $reply = JsonReply::problem(new stdClass(), 429, ['Retry-After' => '5']);

        self::assertSame(['Content-Type' => 'application/problem+json', 'Retry-After' => '5'], $reply->headers);
    }

    public function test_a_problem_reply_keeps_its_content_type_over_a_given_one(): void
    {
        $reply = JsonReply::problem(new stdClass(), 400, ['Content-Type' => 'text/plain']);

        self::assertSame('application/problem+json', $reply->headers['Content-Type']);
    }

    public function test_with_header_adds_a_header_and_keeps_the_others(): void
    {
        $original = JsonReply::created(new stdClass(), '/leads/1');

        $reply = $original->withHeader('ETag', '"3"');

        self::assertSame('"3"', $reply->headers['ETag']);
        self::assertSame('/leads/1', $reply->headers['Location']);
        self::assertSame('application/json', $reply->headers['Content-Type']);
        self::assertSame(201, $reply->status);
        self::assertSame($original->body, $reply->body);
    }

    public function test_with_header_does_not_change_the_original_reply(): void
    {
        $original = JsonReply::ok(new stdClass());

        $original->withHeader('ETag', '"3"');

        self::assertSame(['Content-Type' => 'application/json'], $original->headers);
    }
}
