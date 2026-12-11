<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Domain;

use App\Leads\Domain\DisqualificationReason;
use App\Leads\Domain\Failure\InvalidDisqualificationReason;
use App\Tests\Support\Leads\LeadTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisqualificationReasonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedValues(): iterable
    {
        yield from LeadTexts::accepted(500);
        yield 'several lines and a tab' => ["No budget.\r\n\tAsk again\nnext year.", "No budget.\r\n\tAsk again\nnext year."];
    }

    #[DataProvider('acceptedValues')]
    public function test_a_disqualification_reason_is_trimmed(string $value, string $trimmed): void
    {
        self::assertSame($trimmed, new DisqualificationReason($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield from LeadTexts::refused(500);
        yield from LeadTexts::notUtf8();
    }

    #[DataProvider('refusedValues')]
    public function test_a_malformed_disqualification_reason_is_refused(string $value): void
    {
        try {
            new DisqualificationReason($value);
        } catch (InvalidDisqualificationReason $failure) {
            self::assertSame('invalid-disqualification-reason', $failure->failureCode);
            self::assertSame(
                'A disqualification reason has 1 to 500 characters, none of them a control character other than a tab or a line break.',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('The value was accepted.');
    }

    public function test_a_disqualification_reason_is_equal_by_value(): void
    {
        $value = new DisqualificationReason('Example');

        self::assertTrue($value->equals(new DisqualificationReason(' Example ')));
        self::assertFalse($value->equals(new DisqualificationReason('Another example')));
    }
}
