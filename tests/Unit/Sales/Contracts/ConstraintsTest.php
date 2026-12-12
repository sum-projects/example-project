<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Contracts;

use App\Sales\Contracts\Command\AdvanceDeal;
use App\Sales\Contracts\Command\ChangeDealValue;
use App\Sales\Contracts\Command\LoseDeal;
use App\Sales\Contracts\Command\WinDeal;
use App\Sales\Contracts\Query\GetDeal;
use App\Sales\Contracts\Query\ListDeals;
use App\Tests\Support\Sales\DealMother;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ConstraintsTest extends TestCase
{
    private const string UUID_V4 = '0193a1b2-c3d4-4e5f-8a6b-7c8d9e0f1a2b';

    /**
     * @return iterable<string, array{object}>
     */
    public static function acceptedMessages(): iterable
    {
        yield 'an advanced deal' => [new AdvanceDeal(DealMother::ID)];
        yield 'a won deal' => [new WinDeal(DealMother::ID)];
        yield 'a changed value' => [new ChangeDealValue(DealMother::ID, 275000, 'EUR')];
        yield 'the smallest positive value' => [new ChangeDealValue(DealMother::ID, 1, 'PLN')];
        yield 'a lost deal' => [new LoseDeal(DealMother::ID, 'The customer chose another supplier.')];
        yield 'a reason of the greatest length' => [new LoseDeal(DealMother::ID, str_repeat('ż', 500))];
        yield 'a reason over several lines, with a tab' => [new LoseDeal(DealMother::ID, "Chose a competitor.\r\n\tCheaper.")];
        yield 'a reason of the greatest length with whitespace around it' => [new LoseDeal(DealMother::ID, ' '.str_repeat('a', 500)."\n")];
        yield 'a deal asked for' => [new GetDeal(DealMother::ID)];
        yield 'an identifier in upper case' => [new GetDeal(strtoupper(DealMother::ID))];
        yield 'a list without filters' => [new ListDeals()];
        yield 'a list with every filter' => [new ListDeals('negotiation', DealMother::CUSTOMER_ID, DealMother::OWNER_ID, 1, 1)];
        yield 'a list of won deals' => [new ListDeals(stage: 'won')];
        yield 'a list of lost deals' => [new ListDeals(stage: 'lost')];
        yield 'a list of one customer in upper case' => [new ListDeals(customerId: strtoupper(DealMother::CUSTOMER_ID))];
        yield 'the last page, at its greatest size' => [new ListDeals(page: 1_000_000, perPage: 100)];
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
        foreach (['nothing' => '', 'a word' => 'deal', 'a UUID v4' => self::UUID_V4, 'a trailing newline' => DealMother::ID."\n"] as $case => $id) {
            yield 'AdvanceDeal, deal: '.$case => [new AdvanceDeal($id), 'dealId'];
            yield 'WinDeal, deal: '.$case => [new WinDeal($id), 'dealId'];
            yield 'ChangeDealValue, deal: '.$case => [new ChangeDealValue($id, 100, 'EUR'), 'dealId'];
            yield 'LoseDeal, deal: '.$case => [new LoseDeal($id, 'Too late.'), 'dealId'];
            yield 'GetDeal, deal: '.$case => [new GetDeal($id), 'dealId'];
        }

        foreach (['nothing' => '', 'a word' => 'customer', 'a UUID v4' => self::UUID_V4] as $case => $id) {
            yield 'ListDeals, customer: '.$case => [new ListDeals(customerId: $id), 'customerId'];
            yield 'ListDeals, owner: '.$case => [new ListDeals(ownerId: $id), 'ownerId'];
        }

        yield 'a value of zero' => [new ChangeDealValue(DealMother::ID, 0, 'EUR'), 'valueAmount'];
        yield 'a value below zero' => [new ChangeDealValue(DealMother::ID, -1, 'EUR'), 'valueAmount'];
        yield 'no currency' => [new ChangeDealValue(DealMother::ID, 100, ''), 'valueCurrency'];
        yield 'a currency in lower case' => [new ChangeDealValue(DealMother::ID, 100, 'eur'), 'valueCurrency'];
        yield 'a currency of four letters' => [new ChangeDealValue(DealMother::ID, 100, 'EURO'), 'valueCurrency'];
        yield 'a currency with a trailing newline' => [new ChangeDealValue(DealMother::ID, 100, "EUR\n"), 'valueCurrency'];
        yield 'no reason' => [new LoseDeal(DealMother::ID, ''), 'reason'];
        yield 'a reason of only whitespace' => [new LoseDeal(DealMother::ID, " \t\n"), 'reason'];
        yield 'a reason one character too long' => [new LoseDeal(DealMother::ID, str_repeat('ż', 501)), 'reason'];
        yield 'a reason with a control character' => [new LoseDeal(DealMother::ID, "Too\0late."), 'reason'];
        yield 'a filter by an empty stage' => [new ListDeals(stage: ''), 'stage'];
        yield 'a filter by an unknown stage' => [new ListDeals(stage: 'closed'), 'stage'];
        yield 'a filter by a stage in upper case' => [new ListDeals(stage: 'WON'), 'stage'];
        yield 'page zero' => [new ListDeals(page: 0), 'page'];
        yield 'a page beyond the last one allowed' => [new ListDeals(page: 1_000_001), 'page'];
        yield 'a page of no items' => [new ListDeals(perPage: 0), 'perPage'];
        yield 'a page of too many items' => [new ListDeals(perPage: 101), 'perPage'];
    }

    #[DataProvider('refusedMessages')]
    public function test_a_violation_names_the_property_that_breaks_the_rule(object $message, string $property): void
    {
        self::assertSame([$property], self::violatedProperties($message));
    }

    public function test_every_broken_property_is_reported_at_once(): void
    {
        self::assertSame(
            ['stage', 'customerId', 'ownerId', 'page', 'perPage'],
            self::violatedProperties(new ListDeals('', 'customer', '', 0, 0)),
        );
        self::assertSame(
            ['dealId', 'valueAmount', 'valueCurrency'],
            self::violatedProperties(new ChangeDealValue('', 0, '')),
        );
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
