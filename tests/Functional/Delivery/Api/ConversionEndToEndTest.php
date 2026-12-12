<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Tests\Support\CommittingApiTestCase;
use App\Tests\Support\Leads\LeadMother;

final class ConversionEndToEndTest extends CommittingApiTestCase
{
    public function test_a_lead_taken_from_capture_to_conversion_over_http_has_a_customer_and_a_deal_at_the_links_of_the_answer(): void
    {
        $leadId = $this->takeALeadToConversion();
        $this->request('POST', '/api/v1/leads/'.$leadId.'/convert');
        self::assertSame(202, $this->responseStatus(), $this->content());
        $accepted = $this->body();
        $links = $accepted['links'];
        self::assertIsArray($links);
        $customerLink = $links['customer'];
        $dealLink = $links['deal'];
        self::assertIsString($customerLink);
        self::assertIsString($dealLink);

        $this->request('GET', $customerLink);
        self::assertSame(404, $this->responseStatus(), 'Nothing has left the outbox yet.');
        $this->request('GET', $dealLink);
        self::assertSame(404, $this->responseStatus(), 'Nothing has left the outbox yet.');

        $this->consume('outbox', 1);
        $this->consume('customers', 1);
        $this->consume('sales', 1);

        $this->request('GET', $customerLink);
        self::assertSame(200, $this->responseStatus(), $this->content());
        $customer = $this->body();
        self::assertSame($accepted['customerId'], $customer['id']);
        self::assertSame($leadId, $customer['leadId']);
        self::assertSame('Ada', $customer['firstName']);
        self::assertSame('Nowak', $customer['lastName']);
        self::assertSame('ada@example.com', $customer['email']);
        self::assertSame('Example Ltd', $customer['companyName']);

        $this->request('GET', $dealLink);
        self::assertSame(200, $this->responseStatus(), $this->content());
        $deal = $this->body();
        self::assertSame($accepted['dealId'], $deal['id']);
        self::assertSame($accepted['customerId'], $deal['customerId']);
        self::assertSame($leadId, $deal['leadId']);
        self::assertSame('Example Ltd - initial deal', $deal['title']);
        self::assertSame(['amount' => 150000, 'currency' => 'EUR'], $deal['value']);
        self::assertSame(LeadMother::OWNER_ID, $deal['ownerId']);
        self::assertSame('discovery', $deal['stage']);
        self::assertNull($deal['lossReason']);
        self::assertNull($deal['closedAt']);

        $customerId = $accepted['customerId'];
        self::assertIsString($customerId);
        $dealsOfTheCustomer = '/api/v1/deals?customerId='.$customerId;
        $this->request('GET', $dealsOfTheCustomer);
        self::assertSame(0, $this->body()['total'], 'The deal is not in the list before it was projected.');

        $this->consume('outbox', 1);
        $this->consume('sales', 1);
        $this->refreshTheDealsIndex();

        $this->request('GET', $dealsOfTheCustomer);
        self::assertSame(200, $this->responseStatus(), $this->content());
        self::assertSame([$accepted['dealId']], array_column(self::rows($this->body()['items']), 'id'));
        self::assertSame([], $this->failedRows());
    }

    private function takeALeadToConversion(): string
    {
        $this->request('POST', '/api/v1/leads', ['firstName' => 'Ada', 'lastName' => 'Nowak', 'email' => 'ada@example.com', 'companyName' => 'Example Ltd', 'source' => 'website']);
        self::assertSame(201, $this->responseStatus(), $this->content());
        $leadId = $this->body()['id'];
        self::assertIsString($leadId);

        $this->request('POST', '/api/v1/leads/'.$leadId.'/assign', ['ownerId' => LeadMother::OWNER_ID]);
        $this->request('POST', '/api/v1/leads/'.$leadId.'/contact');
        $this->request('POST', '/api/v1/leads/'.$leadId.'/qualify', ['estimatedValue' => ['amount' => 150000, 'currency' => 'EUR']]);
        self::assertSame(204, $this->responseStatus(), $this->content());

        return $leadId;
    }
}
