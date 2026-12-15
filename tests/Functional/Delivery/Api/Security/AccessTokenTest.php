<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api\Security;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Security\TestTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Clock;

final class AccessTokenTest extends ApiTestCase
{
    private const string PATH = '/api/v1/leads';
    private const string NO_TOKEN_CHALLENGE = 'Bearer realm="crm-api"';
    private const string INVALID_TOKEN_CHALLENGE = 'Bearer realm="crm-api", error="invalid_token"';
    private const string ISSUED_BY_NOBODY_IN_PARTICULAR_VERSION_4 = '9f1c2b3a-4d5e-4f60-8172-a3b4c5d6e7f8';

    public function test_a_request_without_a_token_is_a_401_that_offers_the_bearer_scheme(): void
    {
        $this->withoutToken();

        $this->request('GET', self::PATH);

        $problem = $this->problem(401);
        self::assertSame(self::NO_TOKEN_CHALLENGE, $this->header('WWW-Authenticate'));
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Unauthorized',
            'status' => 401,
            'detail' => 'The request carries no access token.',
            'instance' => self::PATH,
        ], $problem);
    }

    public function test_another_scheme_than_bearer_is_answered_as_no_token(): void
    {
        $this->withAuthorization('Basic '.base64_encode('alice:secret'));

        $this->request('GET', self::PATH);

        $this->problem(401);
        self::assertSame(self::NO_TOKEN_CHALLENGE, $this->header('WWW-Authenticate'));
    }

    public function test_a_token_in_the_query_string_is_not_read(): void
    {
        $this->withoutToken();

        $this->request('GET', self::PATH.'?access_token='.TestTokens::valid());

        $this->problem(401);
        self::assertSame(self::NO_TOKEN_CHALLENGE, $this->header('WWW-Authenticate'));
    }

    /**
     * @param callable(): string $token
     */
    #[DataProvider('tokensThatMustBeRefused')]
    public function test_a_token_that_fails_is_a_401_with_the_invalid_token_challenge(callable $token): void
    {
        $this->withToken($token());

        $this->request('GET', self::PATH);

        $problem = $this->problem(401);
        self::assertSame(self::INVALID_TOKEN_CHALLENGE, $this->header('WWW-Authenticate'));
        self::assertSame('The access token is invalid or has expired.', $problem['detail']);
        self::assertSame(self::PATH, $problem['instance']);
        self::assertSame(['type', 'title', 'status', 'detail', 'instance'], array_keys($problem));
    }

    /**
     * @return iterable<string, array{callable(): string}>
     */
    public static function tokensThatMustBeRefused(): iterable
    {
        yield 'not a token at all' => [static fn (): string => 'not-a-token'];
        yield 'three empty segments' => [static fn (): string => '..'];
        yield 'expired one second ago' => [static fn (): string => TestTokens::valid(['exp' => self::now() - 1])];
        yield 'not valid before the next second' => [static fn (): string => TestTokens::valid(['nbf' => self::now() + 1])];
        yield 'issued in the next second' => [static fn (): string => TestTokens::valid(['iat' => self::now() + 1])];
        yield 'of another issuer' => [static fn (): string => TestTokens::valid(['iss' => 'https://localhost:8443/realms/other'])];
        yield 'of another audience' => [static fn (): string => TestTokens::valid(['aud' => ['another-api']])];
        yield 'without the audience' => [static fn (): string => TestTokens::valid(['aud' => null])];
        yield 'without the issuer' => [static fn (): string => TestTokens::valid(['iss' => null])];
        yield 'without the expiry' => [static fn (): string => TestTokens::valid(['exp' => null])];
        yield 'without the issue time' => [static fn (): string => TestTokens::valid(['iat' => null])];
        yield 'without a subject' => [static fn (): string => TestTokens::valid(['sub' => null])];
        yield 'with a subject that is no uuid' => [static fn (): string => TestTokens::valid(['sub' => 'alice'])];
        yield 'with the nil uuid as subject' => [static fn (): string => TestTokens::valid(['sub' => '00000000-0000-0000-0000-000000000000'])];
        yield 'with the max uuid as subject' => [static fn (): string => TestTokens::valid(['sub' => 'ffffffff-ffff-ffff-ffff-ffffffffffff'])];
        yield 'without a signature algorithm' => [static fn (): string => TestTokens::sign(TestTokens::claims(), 'none')];
        yield 'signed with HS256 and a guessable secret' => [static fn (): string => TestTokens::sign(TestTokens::claims(), 'HS256')];
        yield 'signed by an unknown key under an unknown key id' => [static fn (): string => TestTokens::signedByAnotherKey(TestTokens::claims(), 'unknown-key')];
        yield 'signed by another key under the known key id' => [static fn (): string => TestTokens::signedByAnotherKey(TestTokens::claims())];
        yield 'with a tampered signature' => [static fn (): string => TestTokens::withTamperedSignature(TestTokens::valid())];
        yield 'with a tampered subject' => [static fn (): string => TestTokens::withTamperedPayload(TestTokens::valid(), 'sub', self::ISSUED_BY_NOBODY_IN_PARTICULAR_VERSION_4)];
        yield 'with a tampered expiry' => [static fn (): string => TestTokens::withTamperedPayload(TestTokens::valid(['exp' => self::now() - 1]), 'exp', self::now() + 3600)];
    }

    public function test_a_token_that_expires_in_this_second_is_still_accepted(): void
    {
        $this->withToken(TestTokens::valid(['exp' => self::now()]));

        $this->request('GET', self::PATH);

        self::assertSame(200, $this->responseStatus());
    }

    #[DataProvider('subjectsThatAreRepresentatives')]
    public function test_a_token_whose_subject_is_a_uuid_of_any_version_is_accepted(string $subject): void
    {
        $this->withToken(TestTokens::valid(['sub' => $subject]));

        $this->request('GET', self::PATH);

        self::assertSame(200, $this->responseStatus(), $this->content());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function subjectsThatAreRepresentatives(): iterable
    {
        yield 'version 7' => [TestTokens::REPRESENTATIVE];
        yield 'version 4, as Keycloak makes them' => [self::ISSUED_BY_NOBODY_IN_PARTICULAR_VERSION_4];
        yield 'version 4 in upper case' => [strtoupper(self::ISSUED_BY_NOBODY_IN_PARTICULAR_VERSION_4)];
    }

    public function test_a_token_whose_audience_lists_the_api_among_others_is_accepted(): void
    {
        $this->withToken(TestTokens::valid(['aud' => ['account', 'crm-api']]));

        $this->request('GET', self::PATH);

        self::assertSame(200, $this->responseStatus());
    }

    public function test_a_token_is_checked_before_the_body_of_the_request(): void
    {
        $this->withoutToken();

        $this->rawRequest('POST', self::PATH, '{not json');

        $this->problem(401);
    }

    public function test_a_token_is_checked_before_the_media_type_of_the_request(): void
    {
        $this->withoutToken();

        $this->rawRequest('POST', self::PATH, 'x', 'text/plain');

        $this->problem(401);
    }

    public function test_a_path_that_matches_no_route_is_a_404_without_a_token(): void
    {
        $this->withoutToken();

        $this->request('GET', '/api/v1/nothing-here');

        self::assertSame(404, $this->responseStatus());
    }

    public function test_a_wrong_method_is_a_405_without_a_token(): void
    {
        $this->withoutToken();

        $this->request('DELETE', self::PATH);

        self::assertSame(405, $this->responseStatus());
    }

    public function test_a_refused_token_does_not_cost_the_next_request_with_a_good_one(): void
    {
        $this->withToken('not-a-token');
        $this->request('GET', self::PATH);
        $this->problem(401);

        $this->withToken(TestTokens::valid());
        $this->request('GET', self::PATH);

        self::assertSame(200, $this->responseStatus());
    }

    private static function now(): int
    {
        return Clock::get()->now()->getTimestamp();
    }
}
