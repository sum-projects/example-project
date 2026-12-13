<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Contracts;

use App\Leads\Contracts\Command\AssignLeadOwner;
use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Contracts\Command\ConvertLead;
use App\Leads\Contracts\Command\DisqualifyLead;
use App\Leads\Contracts\Command\MarkLeadContacted;
use App\Leads\Contracts\Command\QualifyLead;
use App\Leads\Contracts\Query\GetLead;
use App\Leads\Contracts\Query\ListLeads;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ConstraintsTest extends TestCase
{
    private const string UUID_V4 = '0193a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b';

    /**
     * @return array<string, string>
     */
    private static function ownersOfEveryAcceptedKind(): array
    {
        return [
            'a UUID v1' => 'c232ab00-9414-11ec-b3c8-9e6bdeced846',
            'a UUID v4' => self::UUID_V4,
            'a UUID v7' => LeadMother::OWNER_ID,
            'a UUID v8' => '2489e9ad-2ee2-8e00-8ec9-32d5f69181c0',
            'a UUID in upper case' => strtoupper(self::UUID_V4),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function ownersThatAreNotAUuid(): array
    {
        return [
            'nothing' => '',
            'a word' => 'owner',
            'the nil UUID' => '00000000-0000-0000-0000-000000000000',
            'version 9' => '0193a1b2-c3d4-9e5f-8a6b-7c8d9e0f1a2b',
            'another variant' => '0193a1b2-c3d4-4e5f-ca6b-7c8d9e0f1a2b',
            'no hyphens' => '0193a1b2c3d44e5f8a6b7c8d9e0f1a2b',
            'a trailing newline' => self::UUID_V4."\n",
        ];
    }

    /**
     * @return iterable<string, array{object}>
     */
    public static function acceptedMessages(): iterable
    {
        yield 'a captured lead' => [self::captureLead()];
        yield 'a captured lead without a company' => [self::captureLead(companyName: null)];
        yield 'an email with whitespace around it' => [self::captureLead(email: " Ada@Example.com\n")];
        yield 'an email of the greatest length' => [self::captureLead(email: ' '.self::email(254).' ')];
        yield 'an identifier in upper case' => [new GetLead(strtoupper(LeadMother::ID))];
        yield 'an assigned owner' => [new AssignLeadOwner(LeadMother::ID, LeadMother::OWNER_ID)];
        yield 'a contacted lead' => [new MarkLeadContacted(LeadMother::ID)];
        yield 'the smallest estimated value' => [new QualifyLead(LeadMother::ID, 1, 'EUR')];
        yield 'a converted lead' => [new ConvertLead(LeadMother::ID, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID)];
        yield 'a list without filters' => [new ListLeads()];
        yield 'a list with every filter' => [new ListLeads('new', LeadMother::OWNER_ID, 'event', 1, 1)];
        yield 'the last page, at its greatest size' => [new ListLeads(page: 1_000_000, perPage: 100)];

        foreach (self::ownersOfEveryAcceptedKind() as $case => $ownerId) {
            yield 'AssignLeadOwner, owner: '.$case => [new AssignLeadOwner(LeadMother::ID, $ownerId)];
            yield 'ListLeads, owner: '.$case => [new ListLeads(ownerId: $ownerId)];
        }

        foreach (LeadTexts::accepted(100) as $case => [$text]) {
            yield 'first name: '.$case => [self::captureLead(firstName: $text)];
            yield 'last name: '.$case => [self::captureLead(lastName: $text)];
        }

        foreach (LeadTexts::accepted(200) as $case => [$text]) {
            yield 'company name: '.$case => [self::captureLead(companyName: $text)];
        }

        foreach (LeadTexts::accepted(500) as $case => [$text]) {
            yield 'reason: '.$case => [new DisqualifyLead(LeadMother::ID, $text)];
        }

        yield 'reason: several lines and a tab' => [new DisqualifyLead(LeadMother::ID, "No budget.\r\n\tAsk again\nnext year.")];
    }

    #[DataProvider('acceptedMessages')]
    public function test_a_valid_message_has_no_violations(object $message): void
    {
        self::assertSame([], self::violatedProperties($message));
    }

    /**
     * @return iterable<string, array{object, string}>
     */
    public static function refusedMessages(): iterable
    {
        foreach (['nothing' => '', 'a word' => 'lead', 'a UUID v4' => self::UUID_V4, 'a trailing newline' => LeadMother::ID."\n"] as $case => $id) {
            yield 'CaptureLead, lead: '.$case => [self::captureLead(leadId: $id), 'leadId'];
            yield 'AssignLeadOwner, lead: '.$case => [new AssignLeadOwner($id, LeadMother::OWNER_ID), 'leadId'];
            yield 'MarkLeadContacted, lead: '.$case => [new MarkLeadContacted($id), 'leadId'];
            yield 'QualifyLead, lead: '.$case => [new QualifyLead($id, 1, 'EUR'), 'leadId'];
            yield 'DisqualifyLead, lead: '.$case => [new DisqualifyLead($id, 'No budget.'), 'leadId'];
            yield 'ConvertLead, lead: '.$case => [new ConvertLead($id, LeadMother::CUSTOMER_ID, LeadMother::DEAL_ID), 'leadId'];
            yield 'ConvertLead, customer: '.$case => [new ConvertLead(LeadMother::ID, $id, LeadMother::DEAL_ID), 'customerId'];
            yield 'ConvertLead, deal: '.$case => [new ConvertLead(LeadMother::ID, LeadMother::CUSTOMER_ID, $id), 'dealId'];
            yield 'GetLead, lead: '.$case => [new GetLead($id), 'leadId'];
        }

        foreach (self::ownersThatAreNotAUuid() as $case => $ownerId) {
            yield 'AssignLeadOwner, owner: '.$case => [new AssignLeadOwner(LeadMother::ID, $ownerId), 'ownerId'];
            yield 'ListLeads, owner: '.$case => [new ListLeads(ownerId: $ownerId), 'ownerId'];
        }

        foreach ([...iterator_to_array(LeadTexts::refused(100)), 'a tab inside' => ["A\tda"], 'a line break inside' => ["A\nda"]] as $case => [$text]) {
            yield 'first name: '.$case => [self::captureLead(firstName: $text), 'firstName'];
            yield 'last name: '.$case => [self::captureLead(lastName: $text), 'lastName'];
        }

        foreach ([...iterator_to_array(LeadTexts::refused(200)), 'a tab inside' => ["A\tda"], 'a line break inside' => ["A\nda"]] as $case => [$text]) {
            yield 'company name: '.$case => [self::captureLead(companyName: $text), 'companyName'];
        }

        foreach (LeadTexts::refused(500) as $case => [$text]) {
            yield 'reason: '.$case => [new DisqualifyLead(LeadMother::ID, $text), 'reason'];
        }

        yield 'an empty email' => [self::captureLead(email: ''), 'email'];
        yield 'an email of only whitespace' => [self::captureLead(email: '  '), 'email'];
        yield 'an email without a domain' => [self::captureLead(email: 'ada@'), 'email'];
        yield 'an email whose domain has no dot' => [self::captureLead(email: 'ada@localhost'), 'email'];
        yield 'an email with a quoted local part' => [self::captureLead(email: '"ada"@example.com'), 'email'];
        yield 'an email outside ASCII' => [self::captureLead(email: 'józef@example.com'), 'email'];
        yield 'an email that is one character too long' => [self::captureLead(email: self::email(255)), 'email'];

        yield 'an empty source' => [self::captureLead(source: ''), 'source'];
        yield 'an unknown source' => [self::captureLead(source: 'newspaper'), 'source'];

        yield 'an estimated value of zero' => [new QualifyLead(LeadMother::ID, 0, 'EUR'), 'estimatedValueAmount'];
        yield 'an estimated value below zero' => [new QualifyLead(LeadMother::ID, -1, 'EUR'), 'estimatedValueAmount'];
        yield 'an empty currency' => [new QualifyLead(LeadMother::ID, 1, ''), 'estimatedValueCurrency'];
        yield 'a currency in lower case' => [new QualifyLead(LeadMother::ID, 1, 'eur'), 'estimatedValueCurrency'];
        yield 'a currency of two letters' => [new QualifyLead(LeadMother::ID, 1, 'EU'), 'estimatedValueCurrency'];
        yield 'a currency of four letters' => [new QualifyLead(LeadMother::ID, 1, 'EURO'), 'estimatedValueCurrency'];
        yield 'a currency with a trailing newline' => [new QualifyLead(LeadMother::ID, 1, "EUR\n"), 'estimatedValueCurrency'];

        yield 'a filter by an empty status' => [new ListLeads(status: ''), 'status'];
        yield 'a filter by an unknown status' => [new ListLeads(status: 'open'), 'status'];
        yield 'a filter by an empty source' => [new ListLeads(source: ''), 'source'];
        yield 'a filter by an unknown source' => [new ListLeads(source: 'newspaper'), 'source'];
        yield 'page zero' => [new ListLeads(page: 0), 'page'];
        yield 'a page beyond the last one allowed' => [new ListLeads(page: 1_000_001), 'page'];
        yield 'a page of no items' => [new ListLeads(perPage: 0), 'perPage'];
        yield 'a page of too many items' => [new ListLeads(perPage: 101), 'perPage'];
    }

    #[DataProvider('refusedMessages')]
    public function test_a_violation_names_the_property_that_breaks_the_rule(object $message, string $property): void
    {
        self::assertSame([$property], self::violatedProperties($message));
    }

    public function test_every_broken_property_is_reported_at_once(): void
    {
        self::assertSame(
            ['leadId', 'firstName', 'lastName', 'email', 'companyName', 'source'],
            self::violatedProperties(new CaptureLead('', '', '', '', '', '')),
        );
    }

    private static function captureLead(
        string $leadId = LeadMother::ID,
        string $firstName = 'Ada',
        string $lastName = 'Nowak',
        string $email = LeadMother::EMAIL,
        ?string $companyName = 'Example Ltd',
        string $source = 'website',
    ): CaptureLead {
        return new CaptureLead($leadId, $firstName, $lastName, $email, $companyName, $source);
    }

    /**
     * @param int<253, 256> $length
     */
    private static function email(int $length): string
    {
        $domain = str_repeat(str_repeat('a', 61).'.', 3).'example.com';

        return str_repeat('a', $length - \strlen($domain) - 1).'@'.$domain;
    }

    /**
     * @return list<string>
     */
    private static function violatedProperties(object $message): array
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $properties = [];
        foreach ($validator->validate($message) as $violation) {
            $properties[$violation->getPropertyPath()] = true;
        }

        return array_keys($properties);
    }
}
