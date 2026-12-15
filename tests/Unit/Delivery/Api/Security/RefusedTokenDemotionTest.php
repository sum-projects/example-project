<?php declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Api\Security;

use App\Delivery\Api\Security\RefusedTokenDemotion;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RefusedTokenDemotionTest extends TestCase
{
    public function test_a_refused_token_is_demoted_to_debug_without_its_trace(): void
    {
        $record = (new RefusedTokenDemotion())($this->record(RefusedTokenDemotion::REFUSED_TOKEN_MESSAGE));

        self::assertSame(Level::Debug, $record->level);
        self::assertSame(['error' => 'The token has expired.', 'exception' => RuntimeException::class], $record->context);
    }

    public function test_a_failure_to_fetch_the_providers_keys_stays_an_error_with_its_trace(): void
    {
        $original = $this->record('An error occurred while requesting OIDC certs.');

        $record = (new RefusedTokenDemotion())($original);

        self::assertSame($original, $record);
    }

    private function record(string $message): LogRecord
    {
        return new LogRecord(
            datetime: new DateTimeImmutable('2026-12-15 12:00:00'),
            channel: 'app',
            level: Level::Error,
            message: $message,
            context: ['error' => 'The token has expired.', 'exception' => RuntimeException::class, 'trace' => '#0 {main}'],
        );
    }
}
