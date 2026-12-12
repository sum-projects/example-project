<?php declare(strict_types=1);

namespace App\Tests\Support\Customers;

use App\Customers\Domain\CompanyName;
use App\Customers\Domain\Customer;
use App\Customers\Domain\CustomerId;
use App\Customers\Domain\CustomerStatus;
use App\Customers\Domain\LeadId;
use App\Customers\Domain\PersonName;
use App\Shared\Domain\Email;
use App\Tests\Support\FixedClock;

final readonly class CustomerMother
{
    public const string ID = '0193a1b2-0000-7000-8000-0000000000c1';
    public const string LEAD_ID = '0193a1b2-0000-7000-8000-000000000001';

    public const string EMAIL = 'ada@example.com';

    public const string REGISTERED_AT = '2026-11-14T14:00:01Z';
    public const string ARCHIVED_AT = '2026-11-14T15:00:00Z';

    public static function active(string $id = self::ID): Customer
    {
        $customer = Customer::registerFromLead(
            CustomerId::fromString($id),
            LeadId::fromString(self::LEAD_ID),
            new PersonName('Ada', 'Nowak'),
            new Email(self::EMAIL),
            new CompanyName('Example Ltd'),
            new FixedClock(self::REGISTERED_AT),
        );

        return self::stored($customer);
    }

    public static function archived(string $id = self::ID): Customer
    {
        $customer = self::active($id);
        $customer->archive(new FixedClock(self::ARCHIVED_AT));

        return self::stored($customer);
    }

    public static function inStatus(CustomerStatus $status): Customer
    {
        return match ($status) {
            CustomerStatus::Active => self::active(),
            CustomerStatus::Archived => self::archived(),
        };
    }

    private static function stored(Customer $customer): Customer
    {
        $customer->releaseEvents();

        return $customer;
    }
}
