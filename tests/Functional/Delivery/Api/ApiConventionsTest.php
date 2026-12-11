<?php declare(strict_types=1);

namespace App\Tests\Functional\Delivery\Api;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

final class ApiConventionsTest extends ApiTestCase
{
    private const string VALID_BODY = '{"firstName":"Ada","lastName":"Nowak","email":"ada@example.com","source":"website"}';

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBodiesThatAreNoJson(): iterable
    {
        yield 'malformed' => ['{"firstName": '];
        yield 'empty' => [''];
        yield 'plain text' => ['hello'];
    }

    #[DataProvider('provideBodiesThatAreNoJson')]
    public function test_a_body_that_is_no_json_is_a_400_about_blank(string $body): void
    {
        $this->rawRequest('POST', '/api/v1/leads', $body);

        $problem = $this->problem(400);
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Bad Request', $problem['title']);
        self::assertSame(400, $problem['status']);
        self::assertSame('/api/v1/leads', $problem['instance']);
        self::assertSame(0, $this->leadCount());
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideBodiesOfTheWrongShape(): iterable
    {
        yield 'an empty object' => ['{}', ['firstName', 'lastName', 'email', 'source']];
        yield 'a list' => ['[1, 2]', ['firstName', 'lastName', 'email', 'source']];
        yield 'a string' => ['"lead"', ['firstName', 'lastName', 'email', 'source']];
        yield 'null' => ['null', ['firstName', 'lastName', 'email', 'source']];
        yield 'a missing property' => ['{"firstName":"Ada","lastName":"Nowak","email":"a@example.com"}', ['source']];
        yield 'properties of the wrong types' => ['{"firstName":5,"lastName":["Nowak"],"email":true,"source":"website"}', ['firstName', 'lastName', 'email']];
        yield 'a null where a string is due' => ['{"firstName":"Ada","lastName":null,"email":"a@example.com","source":"website"}', ['lastName']];
        yield 'a company of the wrong type' => ['{"firstName":"Ada","lastName":"Nowak","email":"a@example.com","source":"website","companyName":12}', ['companyName']];
    }

    /**
     * @param list<string> $properties
     */
    #[DataProvider('provideBodiesOfTheWrongShape')]
    public function test_a_body_of_the_wrong_shape_is_a_422_that_names_each_property_that_is_wrong(string $body, array $properties): void
    {
        $this->rawRequest('POST', '/api/v1/leads', $body);

        $problem = $this->problem(422);
        self::assertSame('https://crm.example/problems/validation-failed', $problem['type']);
        self::assertEqualsCanonicalizing($properties, self::violatedProperties($problem));
        self::assertSame(0, $this->leadCount());
    }

    public function test_a_type_error_is_reported_before_the_rules_on_values(): void
    {
        $this->rawRequest('POST', '/api/v1/leads', '{"firstName":5,"lastName":"Nowak","email":"not-an-email","source":"website"}');

        self::assertSame(['firstName'], self::violatedProperties($this->problem(422)));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideContentTypesThatAreNoJson(): iterable
    {
        yield 'plain text' => ['text/plain'];
        yield 'a form' => ['application/x-www-form-urlencoded'];
        yield 'xml' => ['application/xml'];
        yield 'none' => [null];
    }

    #[DataProvider('provideContentTypesThatAreNoJson')]
    public function test_a_body_that_is_not_declared_as_json_is_a_415(?string $contentType): void
    {
        $this->rawRequest('POST', '/api/v1/leads', self::VALID_BODY, $contentType);

        $problem = $this->problem(415);
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Unsupported Media Type', $problem['title']);
        self::assertSame(0, $this->leadCount());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIdentifiersThatAreNotUuidV7(): iterable
    {
        yield 'not a uuid' => ['not-an-id'];
        yield 'a uuid v4' => ['0b3d2c9e-4d5a-4b0e-8c1d-9a7e6f5d4c3b'];
        yield 'a uuid v4 in upper case' => ['0B3D2C9E-4D5A-4B0E-8C1D-9A7E6F5D4C3B'];
        yield 'a uuid without hyphens' => ['0193a1b200007000800000000000ffff'];
        yield 'a number' => ['42'];
    }

    #[DataProvider('provideIdentifiersThatAreNotUuidV7')]
    public function test_an_identifier_in_the_path_that_is_no_uuid_v7_is_a_400_on_every_kind_of_endpoint(string $id): void
    {
        foreach ([['GET', ''], ['POST', '/convert'], ['POST', '/contact']] as [$method, $suffix]) {
            $this->request($method, '/api/v1/leads/'.$id.$suffix);

            $problem = $this->problem(400);
            self::assertSame('about:blank', $problem['type']);
            self::assertSame('Bad Request', $problem['title']);
            self::assertSame('/api/v1/leads/'.$id.$suffix, $problem['instance']);
        }
    }

    public function test_an_identifier_in_the_path_is_checked_before_the_body_is_read(): void
    {
        $this->rawRequest('POST', '/api/v1/leads/not-an-id/assign', '{bad');

        self::assertSame('The identifier in the path is not a UUID v7.', $this->problem(400)['detail']);
    }

    public function test_an_identifier_in_the_body_that_is_no_uuid_v7_is_a_422_and_not_a_400(): void
    {
        $id = $this->captured();

        $this->request('POST', '/api/v1/leads/'.$id.'/assign', ['ownerId' => '0b3d2c9e-4d5a-4b0e-8c1d-9a7e6f5d4c3b']);

        self::assertSame(['ownerId'], self::violatedProperties($this->problem(422)));
    }

    public function test_an_identifier_in_a_filter_that_is_no_uuid_v7_is_a_422_and_not_a_400(): void
    {
        $this->request('GET', '/api/v1/leads?ownerId=someone');

        self::assertSame([['property' => 'ownerId', 'message' => 'This is not a valid UUID.']], self::rows($this->problem(422)['violations']));
    }

    public function test_a_page_that_is_no_number_is_a_422_that_names_it(): void
    {
        $this->request('GET', '/api/v1/leads?page=abc');

        self::assertSame([['property' => 'page', 'message' => 'This value should be of type int.']], self::rows($this->problem(422)['violations']));
    }

    public function test_a_page_size_beyond_the_maximum_is_a_422_that_names_it(): void
    {
        $this->request('GET', '/api/v1/leads?perPage=101');

        self::assertSame(['perPage'], self::violatedProperties($this->problem(422)));
    }

    public function test_a_route_that_does_not_exist_under_api_is_a_404_about_blank(): void
    {
        $this->request('GET', '/api/v1/nothing-here');

        $problem = $this->problem(404);
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Not Found', $problem['title']);
        self::assertSame('/api/v1/nothing-here', $problem['instance']);
    }

    public function test_a_path_under_api_outside_the_versioned_base_is_a_404_about_blank(): void
    {
        $this->request('GET', '/api/leads');

        self::assertSame('about:blank', $this->problem(404)['type']);
    }

    public function test_a_method_that_the_route_does_not_accept_is_a_405_that_says_which_are_allowed(): void
    {
        $this->request('DELETE', '/api/v1/leads');

        $problem = $this->problem(405);
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Method Not Allowed', $problem['title']);
        $allow = array_map(trim(...), explode(',', (string) $this->header('Allow')));
        sort($allow);
        self::assertSame(['GET', 'POST'], $allow);
    }

    public function test_an_action_that_is_a_post_is_a_405_for_a_get(): void
    {
        $this->request('GET', '/api/v1/leads/'.$this->uuid().'/convert');

        self::assertSame('POST', $this->header('Allow'));
        self::assertSame(405, $this->problem(405)['status']);
    }

    public function test_a_problem_does_not_expose_the_internals_of_the_application(): void
    {
        $this->request('GET', '/api/v1/nothing-here');

        $this->problem(404);
        foreach (['trace', 'class', 'file', 'line', 'exception'] as $internal) {
            self::assertArrayNotHasKey($internal, $this->body());
        }
    }

    public function test_the_health_endpoint_is_not_touched_by_the_problem_details(): void
    {
        $this->request('GET', '/health');

        self::assertSame(200, $this->responseStatus());
        self::assertSame('application/json', $this->header('Content-Type'));
        self::assertSame(['status', 'checks'], array_keys($this->body()));
    }

    public function test_an_unknown_path_outside_api_is_not_answered_as_problem_details(): void
    {
        $this->request('GET', '/nothing-here');

        self::assertSame(404, $this->responseStatus());
        self::assertNotSame('application/problem+json', $this->header('Content-Type'));
    }

    public function test_every_route_of_the_channel_is_described_in_the_openapi_description(): void
    {
        $this->request('GET', '/api/doc.json');
        self::assertSame(200, $this->responseStatus());
        $paths = $this->body()['paths'];
        self::assertIsArray($paths);

        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api/v1/')) {
                continue;
            }

            $operations = $paths[$route->getPath()] ?? [];
            self::assertIsArray($operations, $name);
            foreach ($route->getMethods() as $method) {
                self::assertArrayHasKey(strtolower($method), $operations, \sprintf('The route %s is described.', $name));
            }
        }
    }
}
