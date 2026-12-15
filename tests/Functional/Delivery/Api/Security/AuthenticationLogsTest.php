<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api\Security;

use App\Delivery\Api\Security\RefusedTokenDemotion;
use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Logging\CapturedLogs;
use App\Tests\Support\Security\TestTokens;

final class AuthenticationLogsTest extends ApiTestCase
{
    public function test_a_refused_token_is_logged_as_information_without_the_token(): void
    {
        $token = TestTokens::valid(['aud' => ['another-api']]);
        $this->withToken($token);

        $this->request('GET', '/api/v1/leads');

        $logs = $this->logs();
        self::assertTrue($logs->hasInfoThatContains('A request was refused for its access token.'));
        $written = $logs->asTheApplicationWritesThem();
        self::assertStringContainsString('A request was refused for its access token.', $written);
        self::assertStringNotContainsString($token, $written);
        self::assertStringNotContainsString(explode('.', $token)[2], $written);
    }

    public function test_a_refused_token_leaves_no_error_and_no_trace_in_the_logs(): void
    {
        $this->withToken(TestTokens::valid(['aud' => ['another-api']]));

        $this->request('GET', '/api/v1/leads');

        $logs = $this->logs();
        self::assertSame(401, $this->responseStatus());
        self::assertFalse($logs->hasErrorRecords());
        self::assertTrue($logs->hasDebugThatContains(RefusedTokenDemotion::REFUSED_TOKEN_MESSAGE));
        foreach ($logs->getRecords() as $record) {
            self::assertArrayNotHasKey('trace', $record->context);
        }
    }

    public function test_the_subject_of_an_authenticated_request_is_in_no_log_record(): void
    {
        $this->request('GET', '/api/v1/leads');

        self::assertSame(200, $this->responseStatus());
        self::assertStringNotContainsString(TestTokens::REPRESENTATIVE, $this->logs()->asTheApplicationWritesThem());
    }

    public function test_the_token_of_an_authenticated_request_is_in_no_log_record(): void
    {
        $token = TestTokens::valid();
        $this->withToken($token);

        $this->request('GET', '/api/v1/leads');

        self::assertStringNotContainsString($token, $this->logs()->asTheApplicationWritesThem());
    }

    public function test_the_subject_of_a_refused_token_is_in_no_log_record(): void
    {
        $this->withToken(TestTokens::valid(['aud' => ['another-api']]));

        $this->request('GET', '/api/v1/leads');

        self::assertSame(401, $this->responseStatus());
        self::assertStringNotContainsString(TestTokens::REPRESENTATIVE, $this->logs()->asTheApplicationWritesThem());
    }

    private function logs(): CapturedLogs
    {
        $logs = $this->service(CapturedLogs::class);
        \assert($logs instanceof CapturedLogs);

        return $logs;
    }
}
