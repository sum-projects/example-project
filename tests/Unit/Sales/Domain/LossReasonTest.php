<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\Failure\InvalidLossReason;
use App\Sales\Domain\LossReason;
use App\Tests\Support\Sales\SalesTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LossReasonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedValues(): iterable
    {
        yield from SalesTexts::accepted(500);
        yield 'several lines and a tab' => ["Chose a competitor.\r\n\tCheaper\nand faster.", "Chose a competitor.\r\n\tCheaper\nand faster."];
    }

    #[DataProvider('acceptedValues')]
    public function test_a_loss_reason_is_trimmed(string $value, string $trimmed): void
    {
        self::assertSame($trimmed, new LossReason($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield from SalesTexts::refused(500);
        yield from SalesTexts::notUtf8();
    }

    #[DataProvider('refusedValues')]
    public function test_a_malformed_loss_reason_is_refused(string $value): void
    {
        try {
            new LossReason($value);
        } catch (InvalidLossReason $failure) {
            self::assertSame('invalid-loss-reason', $failure->failureCode);
            self::assertSame(
                'A loss reason has 1 to 500 characters, none of them a control character other than a tab or a line break.',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_a_loss_reason_is_equal_by_value(): void
    {
        $value = new LossReason('Example');

        self::assertTrue($value->equals(new LossReason(' Example ')));
        self::assertFalse($value->equals(new LossReason('Another example')));
    }
}
