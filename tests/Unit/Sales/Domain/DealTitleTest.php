<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Sales\Domain\DealTitle;
use App\Sales\Domain\Failure\InvalidDealTitle;
use App\Tests\Support\Sales\SalesTexts;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DealTitleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedValues(): iterable
    {
        yield from SalesTexts::accepted(255);
    }

    #[DataProvider('acceptedValues')]
    public function test_a_deal_title_is_trimmed(string $value, string $trimmed): void
    {
        self::assertSame($trimmed, new DealTitle($value)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield from SalesTexts::refused(255);
        yield from SalesTexts::notUtf8();
        yield 'a tab inside' => ["Example\tdeal"];
        yield 'a line break inside' => ["Example\ndeal"];
    }

    #[DataProvider('refusedValues')]
    public function test_a_malformed_deal_title_is_refused(string $value): void
    {
        self::assertRefused(static fn (): DealTitle => new DealTitle($value));
    }

    public function test_the_initial_title_of_a_lead_with_a_company_names_the_company(): void
    {
        self::assertSame('Example Ltd - initial deal', DealTitle::initial('Example Ltd', 'Ada', 'Nowak')->value);
    }

    public function test_the_initial_title_of_a_lead_without_a_company_names_the_person(): void
    {
        self::assertSame('Ada Nowak - initial deal', DealTitle::initial(null, 'Ada', 'Nowak')->value);
    }

    public function test_each_part_of_the_initial_title_is_trimmed_first(): void
    {
        self::assertSame('Example Ltd - initial deal', DealTitle::initial("\u{00A0} Example Ltd\t", 'Ada', 'Nowak')->value);
        self::assertSame('Ada Nowak - initial deal', DealTitle::initial(null, " Ada\n", "\tNowak ")->value);
    }

    public function test_the_initial_title_of_a_lead_with_a_company_does_not_depend_on_the_name_of_the_person(): void
    {
        self::assertSame('Example Ltd - initial deal', DealTitle::initial('Example Ltd', ' ', '')->value);
    }

    public function test_the_longest_initial_title_under_the_rules_of_leads_is_accepted(): void
    {
        $longestName = str_repeat('ż', 100);

        $title = DealTitle::initial(null, $longestName, $longestName);

        self::assertSame(216, mb_strlen($title->value));
        self::assertSame($longestName.' '.$longestName.' - initial deal', $title->value);
    }

    public function test_an_initial_title_of_the_greatest_length_is_accepted(): void
    {
        self::assertSame(255, mb_strlen(DealTitle::initial(str_repeat('ż', 240), 'Ada', 'Nowak')->value));
    }

    public function test_an_initial_title_one_character_too_long_is_refused(): void
    {
        self::assertRefused(static fn (): DealTitle => DealTitle::initial(str_repeat('ż', 241), 'Ada', 'Nowak'));
    }

    /**
     * @return iterable<string, array{?string, string, string}>
     */
    public static function refusedParts(): iterable
    {
        foreach (['nothing' => '', 'only spaces' => '   ', 'only no-break spaces' => "\u{00A0}\u{00A0}", 'only a line break' => "\n"] as $case => $blank) {
            yield 'a company of '.$case.', which does not fall back to the person' => [$blank, 'Ada', 'Nowak'];
            yield 'a first name of '.$case => [null, $blank, 'Nowak'];
            yield 'a last name of '.$case => [null, 'Ada', $blank];
        }

        yield 'a company that is not UTF-8' => ["Jos\xE9 Ltd", 'Ada', 'Nowak'];
        yield 'a first name that is not UTF-8' => [null, "Jos\xE9", 'Nowak'];
        yield 'a last name that is not UTF-8' => [null, 'Ada', "Jos\xE9"];
        yield 'a control character inside the company' => ["Example\0Ltd", 'Ada', 'Nowak'];
        yield 'a control character inside the first name' => [null, "A\eda", 'Nowak'];
        yield 'a tab inside the last name' => [null, 'Ada', "No\twak"];
    }

    #[DataProvider('refusedParts')]
    public function test_an_initial_title_from_a_malformed_part_is_refused(?string $companyName, string $firstName, string $lastName): void
    {
        self::assertRefused(static fn (): DealTitle => DealTitle::initial($companyName, $firstName, $lastName));
    }

    public function test_a_deal_title_is_equal_by_value(): void
    {
        $value = new DealTitle('Example deal');

        self::assertTrue($value->equals(new DealTitle(' Example deal ')));
        self::assertFalse($value->equals(new DealTitle('Another deal')));
    }

    /**
     * @param Closure(): DealTitle $build
     */
    private static function assertRefused(Closure $build): void
    {
        try {
            $build();
        } catch (InvalidDealTitle $failure) {
            self::assertSame('invalid-deal-title', $failure->failureCode);
            self::assertSame(
                'A deal title has 1 to 255 characters, none of them a control character; an initial title needs the name of the customer.',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('The title was accepted.');
    }
}
