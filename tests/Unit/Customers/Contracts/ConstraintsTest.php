<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Contracts;

use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Customers\Contracts\Query\GetCustomer;
use App\Customers\Contracts\Query\ListCustomers;
use App\Tests\Support\Customers\CustomerMother;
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
        yield 'an archived customer' => [new ArchiveCustomer(CustomerMother::ID)];
        yield 'a customer asked for' => [new GetCustomer(CustomerMother::ID)];
        yield 'an identifier in upper case' => [new GetCustomer(strtoupper(CustomerMother::ID))];
        yield 'a list without filters' => [new ListCustomers()];
        yield 'a list of active customers' => [new ListCustomers('active', 1, 1)];
        yield 'a list of archived customers' => [new ListCustomers('archived')];
        yield 'the last page, at its greatest size' => [new ListCustomers(page: 1_000_000, perPage: 100)];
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
        foreach (['nothing' => '', 'a word' => 'customer', 'a UUID v4' => self::UUID_V4, 'a trailing newline' => CustomerMother::ID."\n"] as $case => $id) {
            yield 'ArchiveCustomer, customer: '.$case => [new ArchiveCustomer($id), 'customerId'];
            yield 'GetCustomer, customer: '.$case => [new GetCustomer($id), 'customerId'];
        }

        yield 'a filter by an empty status' => [new ListCustomers(status: ''), 'status'];
        yield 'a filter by an unknown status' => [new ListCustomers(status: 'deleted'), 'status'];
        yield 'a filter by a status in upper case' => [new ListCustomers(status: 'ACTIVE'), 'status'];
        yield 'page zero' => [new ListCustomers(page: 0), 'page'];
        yield 'a page beyond the last one allowed' => [new ListCustomers(page: 1_000_001), 'page'];
        yield 'a page of no items' => [new ListCustomers(perPage: 0), 'perPage'];
        yield 'a page of too many items' => [new ListCustomers(perPage: 101), 'perPage'];
    }

    #[DataProvider('refusedMessages')]
    public function test_a_violation_names_the_property_that_breaks_the_rule(object $message, string $property): void
    {
        self::assertSame([$property], self::violatedProperties($message));
    }

    public function test_every_broken_property_is_reported_at_once(): void
    {
        self::assertSame(['status', 'page', 'perPage'], self::violatedProperties(new ListCustomers('', 0, 0)));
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
