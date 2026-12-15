<?php declare(strict_types=1);

namespace App\Tests\Support\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Stringable;
use Throwable;

final class CapturedLogs extends TestHandler
{
    public function everythingWritten(): string
    {
        $text = '';
        foreach ($this->getRecords() as $record) {
            $text .= $record->message."\n".$this->describe($record->context)."\n".$this->describe($record->extra)."\n";
        }

        return $text;
    }

    public function asTheApplicationWritesThem(): string
    {
        $formatter = new JsonFormatter();
        $lines = '';
        foreach ($this->getRecords() as $record) {
            $lines .= $formatter->format($record);
        }

        return $lines;
    }

    private function describe(mixed $value): string
    {
        if ($value instanceof Throwable) {
            return $this->describeException($value);
        }

        if (\is_array($value)) {
            return implode("\n", array_map($this->describe(...), $value));
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        return \is_scalar($value) ? (string) $value : '';
    }

    private function describeException(Throwable $exception): string
    {
        $text = $exception->getMessage()."\n".$exception->getTraceAsString()."\n";
        foreach ($exception->getTrace() as $frame) {
            $text .= $this->describe($frame['args'] ?? [])."\n";
        }

        $previous = $exception->getPrevious();

        return $text.(null === $previous ? '' : $this->describeException($previous));
    }
}
