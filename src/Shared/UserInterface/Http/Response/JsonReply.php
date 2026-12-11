<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http\Response;

use Symfony\Component\HttpFoundation\Response;

final readonly class JsonReply
{
    private const string JSON = 'application/json';
    private const string PROBLEM_JSON = 'application/problem+json';

    /**
     * @param array<string, string> $headers
     */
    private function __construct(
        public ?object $body,
        public int $status,
        public array $headers,
    ) {
    }

    public static function ok(object $body): self
    {
        return new self($body, Response::HTTP_OK, ['Content-Type' => self::JSON]);
    }

    public static function created(object $body, string $location): self
    {
        return new self($body, Response::HTTP_CREATED, ['Content-Type' => self::JSON, 'Location' => $location]);
    }

    public static function accepted(object $body): self
    {
        return new self($body, Response::HTTP_ACCEPTED, ['Content-Type' => self::JSON]);
    }

    public static function noContent(): self
    {
        return new self(null, Response::HTTP_NO_CONTENT, []);
    }

    public static function withStatus(object $body, int $status): self
    {
        return new self($body, $status, ['Content-Type' => self::JSON]);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function problem(object $problem, int $status, array $headers = []): self
    {
        return new self($problem, $status, ['Content-Type' => self::PROBLEM_JSON] + $headers);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->body, $this->status, [$name => $value] + $this->headers);
    }
}
