<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Leads\Domain\LeadStatus;
use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Leads\LeadMother;

final class GetAndListLeadsEndpointTest extends ApiTestCase
{
    public function test_a_lead_is_answered_in_the_representation_of_the_api(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $this->request('GET', '/api/v1/leads/'.$id);

        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        self::assertSame([
            'id' => $id,
            'firstName' => 'Ada',
            'lastName' => 'Nowak',
            'email' => 'ada@example.com',
            'companyName' => 'Example Ltd',
            'source' => 'website',
            'status' => 'qualified',
            'ownerId' => LeadMother::OWNER_ID,
            'estimatedValue' => ['amount' => 150000, 'currency' => 'EUR'],
            'disqualificationReason' => null,
            'createdAt' => '2026-11-14T10:00:00Z',
            'updatedAt' => '2026-11-14T10:00:00Z',
        ], $this->body());
    }

    public function test_a_lead_without_company_owner_or_value_shows_nulls(): void
    {
        $id = $this->uuid();
        $this->commands()->dispatch(new \App\Leads\Contracts\Command\CaptureLead($id, 'Ada', 'Nowak', 'ada@example.com', null, 'cold_call'));

        $this->request('GET', '/api/v1/leads/'.$id);

        $body = $this->body();
        self::assertNull($body['companyName']);
        self::assertNull($body['ownerId']);
        self::assertNull($body['estimatedValue']);
        self::assertNull($body['disqualificationReason']);
        self::assertSame('cold_call', $body['source']);
    }

    public function test_an_identifier_in_upper_case_addresses_the_same_lead(): void
    {
        $id = $this->captured();

        $this->request('GET', '/api/v1/leads/'.strtoupper($id));

        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame($id, $this->body()['id']);
    }

    public function test_a_lead_that_does_not_exist_is_a_404_with_the_code_of_the_failure(): void
    {
        $id = $this->uuid();

        $this->request('GET', '/api/v1/leads/'.$id);

        $problem = $this->problem(404);
        self::assertSame('https://crm.example/problems/lead-not-found', $problem['type']);
        self::assertSame('Lead not found', $problem['title']);
        self::assertSame(404, $problem['status']);
        self::assertSame(\sprintf('No lead has the identifier "%s".', $id), $problem['detail']);
        self::assertSame('/api/v1/leads/'.$id, $problem['instance']);
    }

    public function test_the_list_has_the_items_the_page_and_the_total(): void
    {
        $id = $this->captured();

        $this->request('GET', '/api/v1/leads');

        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        $body = $this->body();
        self::assertSame(['items', 'page', 'perPage', 'total'], array_keys($body));
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['perPage']);
        self::assertSame(1, $body['total']);
        $items = self::rows($body['items']);
        self::assertSame($id, $items[0]['id']);
        self::assertSame(['id', 'firstName', 'lastName', 'email', 'companyName', 'source', 'status', 'ownerId', 'estimatedValue', 'disqualificationReason', 'createdAt', 'updatedAt'], array_keys($items[0]));
    }

    public function test_an_empty_list_is_what_the_documentation_shows(): void
    {
        $this->request('GET', '/api/v1/leads');

        self::assertSame('{"items":[],"page":1,"perPage":20,"total":0}', $this->content());
    }

    public function test_the_filters_and_the_page_come_from_the_query_string(): void
    {
        $this->leadInStatus(LeadStatus::Contacted, 'contacted@example.com');
        $this->captured(email: 'new@example.com');

        $this->request('GET', '/api/v1/leads?status=contacted&source=website&ownerId='.strtoupper(LeadMother::OWNER_ID).'&page=1&perPage=5');

        $body = $this->body();
        self::assertSame(1, $body['total']);
        self::assertSame(5, $body['perPage']);
        self::assertSame('contacted@example.com', self::rows($body['items'])[0]['email']);
    }

    public function test_a_page_past_the_end_is_empty_and_still_has_the_total(): void
    {
        $this->captured();

        $this->request('GET', '/api/v1/leads?page=7');

        self::assertSame(200, $this->responseStatus());
        self::assertSame(['items' => [], 'page' => 7, 'perPage' => 20, 'total' => 1], $this->body());
    }

    public function test_a_filter_with_a_value_the_list_does_not_know_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/leads?status=won');

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertSame('/api/v1/leads', $problem['instance']);
        self::assertSame([['property' => 'status', 'message' => 'The value you selected is not a valid choice.']], $problem['violations']);
    }

    public function test_a_filter_given_empty_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/leads?status=');

        self::assertSame([['property' => 'status', 'message' => 'The value you selected is not a valid choice.']], $this->problem(422)['violations']);
    }
}
