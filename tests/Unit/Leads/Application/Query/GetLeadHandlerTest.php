<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Application\Query;

use App\Leads\Application\Query\GetLeadHandler;
use App\Leads\Contracts\Query\GetLead;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Tests\Support\Leads\InMemoryLeadReadModel;
use App\Tests\Support\Leads\LeadMother;
use App\Tests\Support\Leads\LeadViewMother;
use PHPUnit\Framework\TestCase;

final class GetLeadHandlerTest extends TestCase
{
    public function test_the_view_of_the_lead_is_returned(): void
    {
        $view = LeadViewMother::withId(LeadMother::ID);
        $handler = new GetLeadHandler(new InMemoryLeadReadModel(
            LeadViewMother::withId('0193a1b2-0000-7000-8000-000000000002'),
            $view,
        ));

        self::assertSame($view, $handler(new GetLead(LeadMother::ID)));
    }

    public function test_an_identifier_is_read_in_upper_case_too(): void
    {
        $view = LeadViewMother::withId(LeadMother::ID);
        $handler = new GetLeadHandler(new InMemoryLeadReadModel($view));

        self::assertSame($view, $handler(new GetLead(strtoupper(LeadMother::ID))));
    }

    public function test_an_unknown_lead_is_not_found(): void
    {
        try {
            new GetLeadHandler(new InMemoryLeadReadModel())(new GetLead(LeadMother::ID));
        } catch (LeadNotFound $failure) {
            self::assertSame('lead-not-found', $failure->failureCode);
            self::assertSame(
                'No lead has the identifier "0193a1b2-0000-7000-8000-000000000001".',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('A lead was found.');
    }
}
