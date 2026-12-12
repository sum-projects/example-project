<?php declare(strict_types=1);

namespace App\Tests\Functional\Customers;

use App\Customers\Contracts\Command\ArchiveCustomer;
use App\Customers\Domain\Failure\CustomerAlreadyArchived;
use App\Customers\Domain\Failure\CustomerNotFound;
use App\Shared\Application\Failure\ValidationFailed;
use App\Tests\Support\Customers\CustomersTestCase;
use App\Tests\Support\Sql;

final class ArchiveCustomerTest extends CustomersTestCase
{
    public function test_archiving_an_active_customer_archives_it_and_keeps_what_it_had(): void
    {
        $id = $this->registered();
        self::mockTime('2026-11-14T15:00:00Z');

        $this->commands()->dispatch(new ArchiveCustomer($id));

        $view = $this->customer($id);
        self::assertSame('archived', $view->status);
        self::assertSame('Example Ltd', $view->companyName);
        self::assertSame('2026-11-14T14:00:00Z', $view->createdAt);
        self::assertSame('2026-11-14T15:00:00Z', $view->updatedAt);
    }

    public function test_archiving_a_customer_publishes_no_integration_event(): void
    {
        $id = $this->registered();

        $this->commands()->dispatch(new ArchiveCustomer($id));

        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_an_archived_customer_cannot_be_archived_again_and_is_left_as_it_was(): void
    {
        $id = $this->registered();
        $this->commands()->dispatch(new ArchiveCustomer($id));
        $before = $this->customer($id);

        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ArchiveCustomer($id)));

        self::assertInstanceOf(CustomerAlreadyArchived::class, $refusal);
        self::assertSame('customer-already-archived', $refusal->failureCode);
        self::assertEquals($before, $this->customer($id));
    }

    public function test_a_customer_nobody_registered_is_not_found(): void
    {
        $refusal = $this->refusal(fn () => $this->commands()->dispatch(new ArchiveCustomer($this->uuid())));

        self::assertInstanceOf(CustomerNotFound::class, $refusal);
        self::assertSame('customer-not-found', $refusal->failureCode);
    }

    public function test_an_identifier_that_is_no_uuid_v7_is_a_validation_failure(): void
    {
        self::assertInstanceOf(ValidationFailed::class, $this->refusal(fn () => $this->commands()->dispatch(new ArchiveCustomer('not-an-id'))));
    }
}
