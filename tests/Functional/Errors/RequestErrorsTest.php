<?php

declare(strict_types=1);

namespace App\Tests\Functional\Errors;

use App\Tests\Support\Http\ApiTestCase;

/**
 * Requests the API cannot even read: a body of the wrong shape (400), a
 * path that matches no route (404) or a method the path does not take
 * (405). No command is built for any of them, and each is answered with a
 * problem, not Symfony's default error page.
 */
final class RequestErrorsTest extends ApiTestCase
{
    private const string ID = '0193a5e0-7b1c-7a3e-9f00-0000000000a1';

    public function testAConstraintViolationPointsAtEachFieldItIsAbout(): void
    {
        $problem = self::problem($this->post('/api/dishes', [
            'name' => 'Bowl',
            'lines' => [['kind' => 'product', 'refId' => 'nope', 'quantity' => ['amount' => '1,5', 'unit' => 'g']]],
        ]), 400, '/problems/invalid-request');

        self::assertSame([
            ['pointer' => '/lines/0/refId', 'message' => 'This value should be a lowercase UUID.'],
            ['pointer' => '/lines/0/quantity/amount', 'message' => 'This value should be a decimal written as a string, like "150" or "0.5".'],
        ], $problem['errors']);
        self::assertSame('The request does not have the expected shape; see errors.', $problem['detail']);
    }

    public function testATypeMismatchPointsAtTheField(): void
    {
        $response = $this->send('POST', '/api/dishes', '{"name": "Bowl", "lines": [{"kind": "product", "refId": "'.self::ID.'", "quantity": {"amount": 150, "unit": "g"}}]}');

        self::assertSame(
            [['pointer' => '/lines/0/quantity/amount', 'message' => 'This value should be of type string.']],
            self::problem($response, 400, '/problems/invalid-request')['errors'],
        );
    }

    public function testATypeMismatchOnAnObjectDoesNotNameAPhpClass(): void
    {
        $response = $this->send('POST', '/api/dishes', '{"name": "Bowl", "lines": "x"}');

        self::assertSame(
            [['pointer' => '/lines', 'message' => 'This value was of an unexpected type.']],
            self::problem($response, 400, '/problems/invalid-request')['errors'],
        );
        self::assertStringNotContainsString('App\\\\', (string) $response->getContent());
    }

    public function testMalformedJsonIsReportedAtTheRoot(): void
    {
        self::assertSame(
            [['pointer' => '', 'message' => 'The body is not valid JSON.']],
            self::problem($this->send('POST', '/api/products', '{"name"'), 400, '/problems/invalid-request')['errors'],
        );
    }

    public function testAnUnknownPathIsA404(): void
    {
        self::assertSame([
            'type' => '/problems/not-found',
            'title' => 'Resource not found',
            'status' => 404,
            'detail' => 'Nothing is served at this path.',
        ], self::problem($this->get('/api/nothing-here'), 404, '/problems/not-found'));
    }

    public function testAnIdFailingTheRouteRequirementIsA404WithoutResourceOrId(): void
    {
        $problem = self::problem($this->get('/api/dishes/42'), 404, '/problems/not-found');

        self::assertArrayNotHasKey('resource', $problem);
        self::assertArrayNotHasKey('id', $problem);
    }

    public function testAWrongMethodIsA405ThatKeepsTheAllowHeader(): void
    {
        $response = $this->send('PUT', '/api/products', '{}');

        $problem = self::problem($response, 405, '/problems/method-not-allowed');
        self::assertSame('POST, GET', $response->headers->get('Allow'));
        self::assertSame('This path accepts only POST, GET.', $problem['detail']);
    }

    /**
     * Outside the table: a client error the framework raises on its own
     * keeps its status, as a problem of type about:blank (RFC 9457).
     */
    public function testABodyThatIsNotJsonIsA415(): void
    {
        $this->client->request('POST', '/api/products', server: ['CONTENT_TYPE' => 'text/plain'], content: 'Rice');

        self::assertSame('Unsupported Media Type', self::problem($this->client->getResponse(), 415, 'about:blank')['title']);
    }
}
