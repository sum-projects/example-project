<?php declare(strict_types=1);

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $mode, $portFile, $logFile] = $arguments;

$server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if (false === $server) {
    fwrite(\STDERR, (string) $errorMessage);
    exit(1);
}

$name = stream_socket_get_name($server, false);
file_put_contents($portFile, (string) (int) substr((string) $name, (int) strrpos((string) $name, ':') + 1));

$deadline = time() + 60;
while (time() < $deadline) {
    $connection = @stream_socket_accept($server, 1);
    if (false === $connection) {
        continue;
    }

    match ($mode) {
        'redis' => serveRedis($connection, $logFile),
        'http' => serveHttp($connection, $logFile),
        default => resetConnection($connection),
    };
}

/**
 * @param resource $connection
 */
function resetConnection($connection): void
{
    usleep(300_000);
    fclose($connection);
}

/**
 * @param resource $connection
 */
function serveHttp($connection, string $logFile): void
{
    stream_set_timeout($connection, 2);
    $request = '';
    $line = fgets($connection);
    $contentLength = 0;
    while (false !== $line && "\r\n" !== $line) {
        $request .= $line;
        if (0 === stripos($line, 'content-length:')) {
            $contentLength = (int) trim(substr($line, 15));
        }
        $line = fgets($connection);
    }
    if ($contentLength > 0) {
        fread($connection, $contentLength);
    }

    file_put_contents($logFile, strtok($request, "\r\n")."\n", \FILE_APPEND);
    fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    fclose($connection);
}

/**
 * @param resource $connection
 */
function serveRedis($connection, string $logFile): void
{
    stream_set_timeout($connection, 2);
    while (false !== ($line = fgets($connection))) {
        if ('*' !== ($line[0] ?? '')) {
            continue;
        }

        $command = [];
        for ($i = (int) substr($line, 1); $i > 0; --$i) {
            $length = (int) substr((string) fgets($connection), 1);
            $command[] = substr((string) fread($connection, max(1, $length + 2)), 0, $length);
        }

        file_put_contents($logFile, json_encode($command)."\n", \FILE_APPEND);
        $command = strtoupper($command[0] ?? '');
        fwrite($connection, 'PING' === $command ? "+PONG\r\n" : "+OK\r\n");
    }
    fclose($connection);
}
