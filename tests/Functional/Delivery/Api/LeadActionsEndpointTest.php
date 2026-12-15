<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Leads\Domain\LeadStatus;
use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Leads\LeadMother;

final class LeadActionsEndpointTest extends ApiTestCase
{
    public function test_assigning_an_owner_answers_204_without_a_body(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/assign', ['ownerId' => LeadMother::OWNER_ID]);

        $this->assertNoContent();
        self::assertSame(LeadMother::OWNER_ID, $this->view($id)->ownerId);
    }

    public function test_assigning_an_owner_that_is_no_uuid_is_a_422_that_names_the_property(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/assign', ['ownerId' => 'someone']);

        $problem = $this->problem(422);
        self::assertSame(['ownerId'], self::violatedProperties($problem));
    }

    public function test_an_owner_issued_by_the_identity_provider_as_a_uuid_v4_is_assigned_and_found_by_the_filter(): void
    {
        $id = $this->captured();
        $ownerIssuedAsUuidV4 = '9b2e4f6a-1c3d-4e5f-8a7b-6c5d4e3f2a1b';

        $this->request('POST', '/api/v1/leads/'.$id.'/assign', ['ownerId' => $ownerIssuedAsUuidV4]);
        self::assertSame(204, $this->client->getResponse()->getStatusCode());

        $this->request('GET', '/api/v1/leads?ownerId='.$ownerIssuedAsUuidV4);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame([$id], array_column(self::rows($this->body()['items']), 'id'));
    }

    public function test_marking_a_lead_as_contacted_answers_204(): void
    {
        $id = $this->captured();
        $this->request('POST', '/api/v1/leads/'.$id.'/assign', ['ownerId' => LeadMother::OWNER_ID]);

        $this->request('POST', '/api/v1/leads/'.$id.'/contact');

        $this->assertNoContent();
        self::assertSame('contacted', $this->view($id)->status);
    }

    public function test_marking_a_lead_without_an_owner_is_a_409(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/contact');

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/lead-has-no-owner', $problem['type']);
        self::assertSame('Lead has no owner', $problem['title']);
        self::assertSame('/api/v1/leads/'.$id.'/contact', $problem['instance']);
    }

    public function test_qualifying_a_lead_answers_204(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $this->request('POST', '/api/v1/leads/'.$id.'/qualify', ['estimatedValue' => ['amount' => 150000, 'currency' => 'EUR']]);

        $this->assertNoContent();
        self::assertSame(150000, $this->view($id)->estimatedValueAmount);
    }

    public function test_an_estimated_value_that_breaks_the_rules_is_reported_under_the_names_of_the_request(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $this->request('POST', '/api/v1/leads/'.$id.'/qualify', ['estimatedValue' => ['amount' => 0, 'currency' => 'eur']]);

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertEqualsCanonicalizing(['estimatedValue.amount', 'estimatedValue.currency'], self::violatedProperties($problem));
        self::assertSame('contacted', $this->view($id)->status);
    }

    public function test_an_estimated_value_of_the_wrong_types_is_reported_under_the_names_of_the_request(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $this->request('POST', '/api/v1/leads/'.$id.'/qualify', ['estimatedValue' => ['amount' => 'a lot', 'currency' => 5]]);

        $problem = $this->problem(422);
        self::assertSame(['estimatedValue.amount', 'estimatedValue.currency'], self::violatedProperties($problem));
    }

    public function test_qualifying_a_lead_that_was_not_contacted_is_a_409(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/qualify', ['estimatedValue' => ['amount' => 100, 'currency' => 'EUR']]);

        self::assertSame('https://crm.example/problems/lead-not-contacted', $this->problem(409)['type']);
    }

    public function test_disqualifying_a_lead_answers_204(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/disqualify', ['reason' => 'No budget this year.']);

        $this->assertNoContent();
        self::assertSame('No budget this year.', $this->view($id)->disqualificationReason);
    }

    public function test_disqualifying_a_closed_lead_is_a_409(): void
    {
        $id = $this->leadInStatus(LeadStatus::Disqualified);

        $this->request('POST', '/api/v1/leads/'.$id.'/disqualify', ['reason' => 'Again.']);

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/lead-already-closed', $problem['type']);
        self::assertSame('A closed lead cannot be changed; the lead is in status "disqualified".', $problem['detail']);
    }

    public function test_converting_a_lead_answers_202_with_the_identifiers_and_the_links_of_what_will_be_created(): void
    {
        $id = $this->leadInStatus(LeadStatus::Qualified);

        $this->request('POST', '/api/v1/leads/'.$id.'/convert');

        self::assertSame(202, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        $body = $this->body();
        self::assertSame(['customerId', 'dealId', 'links'], array_keys($body));
        self::assertIsString($body['customerId']);
        self::assertIsString($body['dealId']);
        self::assertNotSame($body['customerId'], $body['dealId']);
        self::assertSame([
            'customer' => '/api/v1/customers/'.$body['customerId'],
            'deal' => '/api/v1/deals/'.$body['dealId'],
        ], $body['links']);
        self::assertSame('converted', $this->view($id)->status);
    }

    public function test_converting_a_lead_that_is_not_qualified_is_a_409(): void
    {
        $id = $this->leadInStatus(LeadStatus::Contacted);

        $this->request('POST', '/api/v1/leads/'.$id.'/convert');

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/lead-not-qualified', $problem['type']);
        self::assertSame('contacted', $this->view($id)->status);
    }

    public function test_an_action_on_a_lead_that_does_not_exist_is_a_404(): void
    {
        $this->request('POST', '/api/v1/leads/'.$this->uuid().'/contact');

        self::assertSame('https://crm.example/problems/lead-not-found', $this->problem(404)['type']);
    }

    private function assertNoContent(): void
    {
        self::assertSame(204, $this->responseStatus(), $this->content());
        self::assertSame('', $this->content());
    }
}
