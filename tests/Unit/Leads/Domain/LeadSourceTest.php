<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Domain;

use App\Leads\Domain\Failure\UnknownLeadSource;
use App\Leads\Domain\LeadSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LeadSourceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, LeadSource}>
     */
    public static function sources(): iterable
    {
        yield 'website' => ['website', LeadSource::Website];
        yield 'referral' => ['referral', LeadSource::Referral];
        yield 'event' => ['event', LeadSource::Event];
        yield 'cold call' => ['cold_call', LeadSource::ColdCall];
        yield 'other' => ['other', LeadSource::Other];
    }

    #[DataProvider('sources')]
    public function test_a_source_is_found_by_its_name(string $name, LeadSource $source): void
    {
        self::assertSame($source, LeadSource::fromName($name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownNames(): iterable
    {
        yield 'nothing' => [''];
        yield 'an unlisted word' => ['newspaper'];
        yield 'upper case' => ['Website'];
        yield 'surrounding whitespace' => [' website'];
    }

    #[DataProvider('unknownNames')]
    public function test_an_unknown_source_is_refused(string $name): void
    {
        try {
            LeadSource::fromName($name);
        } catch (UnknownLeadSource $failure) {
            self::assertSame('unknown-lead-source', $failure->failureCode);
            self::assertSame('The value is not one of the sources a lead can come from.', $failure->getMessage());

            return;
        }

        self::fail('The source was accepted.');
    }
}
