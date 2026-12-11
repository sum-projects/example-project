<?php declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait OverridesEnvironment
{
    /** @var array<string, array{getenv: string|false, env: ?string, server: ?string}> */
    private array $originalEnvironment = [];

    protected function pointAtClosedPort(string $name): void
    {
        $this->pointAt($name, '127.0.0.1', 1);
    }

    protected function pointAt(string $name, string $host, int $port): void
    {
        $url = $this->currentValue($name);
        $parts = parse_url($url);
        self::assertIsArray($parts, sprintf('%s is not a URL.', $name));

        $userInfo = '';
        if (isset($parts['user'])) {
            $userInfo = $parts['user'].(isset($parts['pass']) ? ':'.$parts['pass'] : '').'@';
        }

        $this->overrideEnvironment($name, sprintf(
            '%s://%s%s:%d%s%s',
            $parts['scheme'] ?? 'http',
            $userInfo,
            $host,
            $port,
            $parts['path'] ?? '',
            isset($parts['query']) ? '?'.$parts['query'] : '',
        ));
    }

    protected function overrideEnvironment(string $name, string $value): void
    {
        if (!isset($this->originalEnvironment[$name])) {
            $env = $_ENV[$name] ?? null;
            $server = $_SERVER[$name] ?? null;
            $this->originalEnvironment[$name] = [
                'getenv' => getenv($name),
                'env' => \is_string($env) ? $env : null,
                'server' => \is_string($server) ? $server : null,
            ];
        }

        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    #[After]
    protected function restoreEnvironment(): void
    {
        foreach ($this->originalEnvironment as $name => $original) {
            false === $original['getenv'] ? putenv($name) : putenv($name.'='.$original['getenv']);

            if (null === $original['env']) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $original['env'];
            }

            if (null === $original['server']) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $original['server'];
            }
        }

        $this->originalEnvironment = [];
    }

    private function currentValue(string $name): string
    {
        $getenv = getenv($name);
        $env = $_ENV[$name] ?? null;
        $server = $_SERVER[$name] ?? null;
        $value = \is_string($getenv) ? $getenv : (\is_string($env) ? $env : $server);
        self::assertIsString($value, sprintf('%s must be defined for the test environment.', $name));

        return $value;
    }
}
