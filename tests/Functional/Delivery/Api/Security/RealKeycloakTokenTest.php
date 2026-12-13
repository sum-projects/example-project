<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api\Security;

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\Security\KeycloakTokens;

final class RealKeycloakTokenTest extends ApiTestCase
{
    public function test_a_token_that_keycloak_issues_to_the_tools_with_the_api_scope_is_accepted(): void
    {
        self::mockTime(false);
        $this->clearTheCachedKeys();
        $this->withToken(KeycloakTokens::tokenOfTheTools());

        $this->request('GET', '/api/v1/leads');

        self::assertSame(200, $this->responseStatus(), $this->content());
    }

    public function test_a_token_that_keycloak_issues_without_the_api_scope_is_refused_for_its_audience(): void
    {
        self::mockTime(false);
        $this->clearTheCachedKeys();
        $this->withToken(KeycloakTokens::tokenOfTheTools(null));

        $this->request('GET', '/api/v1/leads');

        $this->problem(401);
        self::assertSame('Bearer realm="crm-api", error="invalid_token"', $this->header('WWW-Authenticate'));
    }
}
