<?php

declare(strict_types=1);

namespace App\Tests\Support\Http;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base for tests that talk to the application over HTTP: real routing,
 * request mapping, buses, PostgreSQL and serialization. DAMA rolls every
 * test back, so what one request stored is there for the next request of
 * the same test and gone afterwards.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const string UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function get(string $uri): Response
    {
        $this->client->request('GET', $uri);

        return $this->client->getResponse();
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function post(string $uri, array $body = []): Response
    {
        // An empty PHP array would be encoded as a JSON list, and a body is an object.
        return $this->send('POST', $uri, json_encode([] === $body ? new \stdClass() : $body, \JSON_THROW_ON_ERROR));
    }

    /**
     * For bodies json_encode() would never produce: broken JSON, or a number
     * where the API wants a string.
     */
    protected function send(string $method, string $uri, string $content = ''): Response
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: $content);

        return $this->client->getResponse();
    }

    /**
     * The decoded body, after checking that the response says it is JSON.
     */
    protected static function json(Response $response): mixed
    {
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * One field of a JSON object in the body, as a string (an id, mostly).
     */
    protected static function field(Response $response, string $name): string
    {
        $body = self::json($response);
        self::assertIsArray($body);
        self::assertArrayHasKey($name, $body);
        self::assertIsString($body[$name]);

        return $body[$name];
    }
}
