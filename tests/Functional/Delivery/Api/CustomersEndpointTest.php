<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Leads\LeadMother;

final class CustomersEndpointTest extends ApiTestCase
{
    public function test_a_customer_is_answered_in_the_representation_of_the_api(): void
    {
        $id = $this->registered(email: 'ada@example.com', leadId: LeadMother::ID);

        $this->request('GET', '/api/v1/customers/'.$id);

        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        self::assertSame([
            'id' => $id,
            'firstName' => 'Ada',
            'lastName' => 'Nowak',
            'email' => 'ada@example.com',
            'companyName' => 'Example Ltd',
            'status' => 'active',
            'leadId' => LeadMother::ID,
            'createdAt' => '2026-11-14T10:00:00Z',
            'updatedAt' => '2026-11-14T10:00:00Z',
        ], $this->body());
    }

    public function test_a_customer_without_a_company_shows_null(): void
    {
        $id = $this->registered(companyName: null);

        $this->request('GET', '/api/v1/customers/'.$id);

        self::assertNull($this->body()['companyName']);
    }

    public function test_a_customer_that_does_not_exist_is_a_404_with_the_code_of_the_failure(): void
    {
        $id = $this->uuid();

        $this->request('GET', '/api/v1/customers/'.$id);

        $problem = $this->problem(404);
        self::assertSame('https://crm.example/problems/customer-not-found', $problem['type']);
        self::assertSame('Customer not found', $problem['title']);
        self::assertSame(\sprintf('No customer has the identifier "%s".', $id), $problem['detail']);
        self::assertSame('/api/v1/customers/'.$id, $problem['instance']);
    }

    public function test_the_list_has_the_items_the_page_and_the_total(): void
    {
        $id = $this->registered();

        $this->request('GET', '/api/v1/customers');

        self::assertSame(200, $this->responseStatus(), $this->content());
        $body = $this->body();
        self::assertSame(['items', 'page', 'perPage', 'total'], array_keys($body));
        self::assertSame([1, 20, 1], [$body['page'], $body['perPage'], $body['total']]);
        $items = self::rows($body['items']);
        self::assertSame($id, $items[0]['id']);
        self::assertSame(['id', 'firstName', 'lastName', 'email', 'companyName', 'status', 'leadId', 'createdAt', 'updatedAt'], array_keys($items[0]));
    }

    public function test_an_empty_list_is_what_the_documentation_shows(): void
    {
        $this->request('GET', '/api/v1/customers');

        self::assertSame('{"items":[],"page":1,"perPage":20,"total":0}', $this->content());
    }

    public function test_the_filter_and_the_page_come_from_the_query_string(): void
    {
        $archived = $this->registered();
        $this->request('POST', '/api/v1/customers/'.$archived.'/archive');
        $this->registered();

        $this->request('GET', '/api/v1/customers?status=archived&page=1&perPage=5');

        $body = $this->body();
        self::assertSame(1, $body['total']);
        self::assertSame(5, $body['perPage']);
        self::assertSame($archived, self::rows($body['items'])[0]['id']);
    }

    public function test_a_status_the_list_does_not_know_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/customers?status=deleted');

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertSame('/api/v1/customers', $problem['instance']);
        self::assertSame(['status'], self::violatedProperties($problem));
    }

    public function test_a_status_given_empty_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/customers?status=');

        self::assertSame(['status'], self::violatedProperties($this->problem(422)));
    }

    public function test_archiving_a_customer_answers_204_without_a_body(): void
    {
        $id = $this->registered();

        $this->request('POST', '/api/v1/customers/'.$id.'/archive');

        $this->assertNoContent();
        self::assertSame('archived', $this->customer($id)->status);
    }

    public function test_archiving_a_customer_that_does_not_exist_is_a_404(): void
    {
        $this->request('POST', '/api/v1/customers/'.$this->uuid().'/archive');

        self::assertSame('https://crm.example/problems/customer-not-found', $this->problem(404)['type']);
    }

    public function test_archiving_an_archived_customer_is_a_409(): void
    {
        $id = $this->registered();
        $this->request('POST', '/api/v1/customers/'.$id.'/archive');

        $this->request('POST', '/api/v1/customers/'.$id.'/archive');

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/customer-already-archived', $problem['type']);
        self::assertSame('/api/v1/customers/'.$id.'/archive', $problem['instance']);
    }

    private function assertNoContent(): void
    {
        self::assertSame(204, $this->responseStatus(), $this->content());
        self::assertSame('', $this->content());
    }
}
