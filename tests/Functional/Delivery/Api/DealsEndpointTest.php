<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Sales\Domain\DealStage;
use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Leads\LeadMother;

final class DealsEndpointTest extends ApiTestCase
{
    private const string CUSTOMER = '0193a1b2-0000-7000-8000-0000000000c5';

    public function test_a_deal_is_answered_in_the_representation_of_the_api(): void
    {
        $id = $this->opened(customerId: self::CUSTOMER, ownerId: LeadMother::OWNER_ID, leadId: LeadMother::ID);

        $this->request('GET', '/api/v1/deals/'.$id);

        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        self::assertSame([
            'id' => $id,
            'customerId' => self::CUSTOMER,
            'leadId' => LeadMother::ID,
            'title' => 'Example Ltd - initial deal',
            'value' => ['amount' => 150000, 'currency' => 'EUR'],
            'stage' => 'discovery',
            'ownerId' => LeadMother::OWNER_ID,
            'lossReason' => null,
            'createdAt' => '2026-11-14T10:00:00Z',
            'updatedAt' => '2026-11-14T10:00:00Z',
            'closedAt' => null,
        ], $this->body());
    }

    public function test_a_lost_deal_shows_its_reason_and_the_moment_it_closed(): void
    {
        $id = $this->dealInStage(DealStage::Lost);

        $this->request('GET', '/api/v1/deals/'.$id);

        $body = $this->body();
        self::assertSame('lost', $body['stage']);
        self::assertSame('The customer chose another supplier.', $body['lossReason']);
        self::assertSame('2026-11-14T10:00:00Z', $body['closedAt']);
    }

    public function test_a_deal_that_does_not_exist_is_a_404_with_the_code_of_the_failure(): void
    {
        $id = $this->uuid();

        $this->request('GET', '/api/v1/deals/'.$id);

        $problem = $this->problem(404);
        self::assertSame('https://crm.example/problems/deal-not-found', $problem['type']);
        self::assertSame('Deal not found', $problem['title']);
        self::assertSame(\sprintf('No deal has the identifier "%s".', $id), $problem['detail']);
        self::assertSame('/api/v1/deals/'.$id, $problem['instance']);
    }

    public function test_the_list_has_the_items_the_page_and_the_total(): void
    {
        $this->recreateTheDealsIndex();
        $id = $this->openedAndProjected();

        $this->request('GET', '/api/v1/deals');

        self::assertSame(200, $this->responseStatus(), $this->content());
        $body = $this->body();
        self::assertSame(['items', 'page', 'perPage', 'total'], array_keys($body));
        self::assertSame([1, 20, 1], [$body['page'], $body['perPage'], $body['total']]);
        $items = self::rows($body['items']);
        self::assertSame($id, $items[0]['id']);
        self::assertSame(['id', 'customerId', 'leadId', 'title', 'value', 'stage', 'ownerId', 'lossReason', 'createdAt', 'updatedAt', 'closedAt'], array_keys($items[0]));
    }

    public function test_an_empty_list_is_what_the_documentation_shows(): void
    {
        $this->recreateTheDealsIndex();

        $this->request('GET', '/api/v1/deals');

        self::assertSame('{"items":[],"page":1,"perPage":20,"total":0}', $this->content());
    }

    public function test_the_filters_and_the_page_come_from_the_query_string(): void
    {
        $this->recreateTheDealsIndex();
        $wanted = $this->openedAndProjected(customerId: self::CUSTOMER, ownerId: LeadMother::OWNER_ID);
        $this->openedAndProjected(customerId: self::CUSTOMER, ownerId: '0193a1b2-0000-7000-8000-0000000000a2');
        $this->openedAndProjected();

        $this->request('GET', '/api/v1/deals?stage=discovery&customerId='.self::CUSTOMER.'&ownerId='.LeadMother::OWNER_ID.'&page=1&perPage=5');

        $body = $this->body();
        self::assertSame(1, $body['total']);
        self::assertSame(5, $body['perPage']);
        self::assertSame($wanted, self::rows($body['items'])[0]['id']);
    }

    public function test_a_customer_that_is_no_uuid_v7_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/deals?customerId=someone');

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertSame('/api/v1/deals', $problem['instance']);
        self::assertSame(['customerId'], self::violatedProperties($problem));
    }

    public function test_a_stage_the_list_does_not_know_is_a_422_that_names_the_filter(): void
    {
        $this->request('GET', '/api/v1/deals?stage=archived');

        self::assertSame(['stage'], self::violatedProperties($this->problem(422)));
    }

    public function test_advancing_a_deal_answers_204_without_a_body(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/advance');

        $this->assertNoContent();
        self::assertSame('proposal', $this->deal($id)->stage);
    }

    public function test_advancing_a_deal_in_negotiation_is_a_409(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);

        $this->request('POST', '/api/v1/deals/'.$id.'/advance');

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/deal-already-in-negotiation', $problem['type']);
        self::assertSame('/api/v1/deals/'.$id.'/advance', $problem['instance']);
    }

    public function test_advancing_a_deal_that_does_not_exist_is_a_404(): void
    {
        $this->request('POST', '/api/v1/deals/'.$this->uuid().'/advance');

        self::assertSame('https://crm.example/problems/deal-not-found', $this->problem(404)['type']);
    }

    public function test_changing_the_value_answers_204_without_a_body(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/change-value', ['value' => ['amount' => 220000, 'currency' => 'EUR']]);

        $this->assertNoContent();
        self::assertSame(220000, $this->deal($id)->valueAmount);
    }

    public function test_a_value_that_breaks_the_rules_is_reported_under_the_names_of_the_request(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/change-value', ['value' => ['amount' => 0, 'currency' => 'EUR']]);

        self::assertSame(['value.amount'], self::violatedProperties($this->problem(422)));
        self::assertSame(150000, $this->deal($id)->valueAmount);
    }

    public function test_a_value_in_another_currency_is_a_422(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/change-value', ['value' => ['amount' => 220000, 'currency' => 'PLN']]);

        self::assertSame('https://crm.example/problems/deal-currency-mismatch', $this->problem(422)['type']);
    }

    public function test_winning_a_deal_in_negotiation_answers_204_without_a_body(): void
    {
        $id = $this->dealInStage(DealStage::Negotiation);

        $this->request('POST', '/api/v1/deals/'.$id.'/win');

        $this->assertNoContent();
        self::assertSame('won', $this->deal($id)->stage);
    }

    public function test_winning_a_deal_that_is_not_in_negotiation_is_a_409(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/win');

        self::assertSame('https://crm.example/problems/deal-not-in-negotiation', $this->problem(409)['type']);
    }

    public function test_losing_a_deal_answers_204_without_a_body(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/lose', ['reason' => 'The customer chose another supplier.']);

        $this->assertNoContent();
        self::assertSame('lost', $this->deal($id)->stage);
    }

    public function test_a_blank_reason_is_a_422_that_names_the_property(): void
    {
        $id = $this->opened();

        $this->request('POST', '/api/v1/deals/'.$id.'/lose', ['reason' => '   ']);

        self::assertSame(['reason'], self::violatedProperties($this->problem(422)));
        self::assertSame('discovery', $this->deal($id)->stage);
    }

    private function openedAndProjected(?string $customerId = null, ?string $ownerId = null): string
    {
        $id = $this->opened(customerId: $customerId, ownerId: $ownerId);
        $this->projected($id);

        return $id;
    }

    private function assertNoContent(): void
    {
        self::assertSame(204, $this->responseStatus(), $this->content());
        self::assertSame('', $this->content());
    }
}
