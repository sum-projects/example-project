<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Leads\Domain\LeadStatus;
use App\Tests\Support\ApiTestCase;

final class CaptureLeadEndpointTest extends ApiTestCase
{
    public function test_capturing_a_lead_answers_201_with_its_location_and_identifier(): void
    {
        $this->request('POST', '/api/v1/leads', ['firstName' => 'Ada', 'lastName' => 'Nowak', 'email' => 'ada@example.com', 'companyName' => 'Example Ltd', 'source' => 'website']);

        self::assertSame(201, $this->responseStatus(), $this->content());
        self::assertSame('application/json', $this->header('Content-Type'));
        $body = $this->body();
        self::assertSame(['id'], array_keys($body));
        self::assertIsString($body['id']);
        self::assertSame('/api/v1/leads/'.$body['id'], $this->header('Location'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $body['id']);
        self::assertSame('ada@example.com', $this->view($body['id'])->email);
    }

    public function test_the_company_may_be_left_out_or_null(): void
    {
        $this->request('POST', '/api/v1/leads', ['firstName' => 'Ada', 'lastName' => 'Nowak', 'email' => 'ada@example.com', 'source' => 'website']);
        self::assertSame(201, $this->responseStatus(), $this->content());

        $this->request('POST', '/api/v1/leads', ['firstName' => 'Grace', 'lastName' => 'Hopper', 'email' => 'grace@example.com', 'companyName' => null, 'source' => 'other']);
        self::assertSame(201, $this->responseStatus(), $this->content());
    }

    public function test_properties_the_api_does_not_know_are_ignored(): void
    {
        $this->request('POST', '/api/v1/leads', ['firstName' => 'Ada', 'lastName' => 'Nowak', 'email' => 'ada@example.com', 'source' => 'website', 'status' => 'converted', 'id' => 'x']);

        self::assertSame(201, $this->responseStatus(), $this->content());
        $capturedId = $this->body()['id'];
        self::assertIsString($capturedId);
        self::assertSame('new', $this->view($capturedId)->status);
    }

    public function test_an_address_that_an_open_lead_has_is_a_409_with_the_code_of_the_failure(): void
    {
        $this->captured(email: 'ada@example.com');

        $this->request('POST', '/api/v1/leads', ['firstName' => 'Grace', 'lastName' => 'Hopper', 'email' => 'ada@example.com', 'source' => 'website']);

        $problem = $this->problem(409);
        self::assertSame('https://crm.example/problems/lead-email-already-taken', $problem['type']);
        self::assertSame('Lead email already taken', $problem['title']);
        self::assertSame(409, $problem['status']);
        self::assertSame('Another lead that is not closed has the same email address.', $problem['detail']);
        self::assertSame('/api/v1/leads', $problem['instance']);
        self::assertArrayNotHasKey('violations', $problem);
        self::assertSame(1, $this->leadCount());
    }

    public function test_the_address_of_a_closed_lead_is_accepted(): void
    {
        $this->leadInStatus(LeadStatus::Disqualified, 'ada@example.com');

        $this->request('POST', '/api/v1/leads', ['firstName' => 'Ada', 'lastName' => 'Nowak', 'email' => 'ada@example.com', 'source' => 'website']);

        self::assertSame(201, $this->responseStatus(), $this->content());
    }

    public function test_values_that_break_the_rules_are_a_422_with_every_violation_named_as_the_client_sent_it(): void
    {
        $this->request('POST', '/api/v1/leads', ['firstName' => '', 'lastName' => 'Nowak', 'email' => 'nope', 'source' => 'newsletter']);

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertSame('Validation failed', $problem['title']);
        self::assertSame('The request contains invalid values.', $problem['detail']);
        self::assertSame('/api/v1/leads', $problem['instance']);
        self::assertEqualsCanonicalizing(['firstName', 'email', 'source'], self::violatedProperties($problem));
        foreach (self::rows($problem['violations']) as $violation) {
            self::assertSame(['property', 'message'], array_keys($violation));
            self::assertNotSame('', $violation['message']);
        }

        self::assertSame(0, $this->leadCount());
    }
}
