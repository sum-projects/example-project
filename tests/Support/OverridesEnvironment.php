<?php declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Attributes\After;

/**
 * Lets a test point the application at another service for the length of the test. The kernel
 * reads its environment variables from the three places below, so all of them are changed and
 * put back.
 */
trait OverridesEnvironment
{
    /** @var array<string, array{getenv: string|false, env: ?string, server: ?string}> */
    private array $originalEnvironment = [];

    /**
     * Points a variable that holds a service URL at a port of the loopback interface of the PHP
     * container that has no listener, keeping the credentials, the path and the query.
     */
    protected function pointAtClosedPort(string $name): void
    {
        $this->pointAt($name, '127.0.0.1', 1);
    }

    /**
     * Points a variable that holds a service URL at a port of the loopback interface that
     * accepts connections and never answers.
     */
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
