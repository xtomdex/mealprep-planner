<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Tests\Support\Http\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ProductsTest extends ApiTestCase
{
    public function testACreatedProductIsAnsweredWith201ItsBodyAndWhereToReadIt(): void
    {
        $response = $this->post('/api/products', ['name' => 'Rice', 'measurementCategory' => 'weight']);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/api/products', $response->headers->get('Location'));
        $id = self::field($response, 'id');
        self::assertMatchesRegularExpression(self::UUID, $id);
        self::assertSame(['id' => $id, 'name' => 'Rice', 'measurementCategory' => 'weight'], self::json($response));
    }

    public function testTheListShowsEveryProductByNameAsABareArray(): void
    {
        $rice = self::field($this->post('/api/products', ['name' => 'Rice', 'measurementCategory' => 'weight']), 'id');
        $oil = self::field($this->post('/api/products', ['name' => 'Olive oil', 'measurementCategory' => 'volume']), 'id');

        $response = $this->get('/api/products');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            ['id' => $oil, 'name' => 'Olive oil', 'measurementCategory' => 'volume'],
            ['id' => $rice, 'name' => 'Rice', 'measurementCategory' => 'weight'],
        ], self::json($response));
    }

    public function testAnEmptyCatalogIsAnEmptyArrayNotAnError(): void
    {
        $response = $this->get('/api/products');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('[]', $response->getContent());
    }

    /**
     * The shape of the request is wrong, so no command is ever built: a 400,
     * and nothing is stored.
     */
    #[DataProvider('malformedBodies')]
    public function testAMalformedRequestIsA400AndStoresNothing(string $body): void
    {
        self::problem($this->send('POST', '/api/products', $body), 400, '/problems/invalid-request');
        self::assertSame('[]', $this->get('/api/products')->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'no name' => ['{"measurementCategory": "weight"}'];
        yield 'no category' => ['{"name": "Rice"}'];
        yield 'a name that is not a string' => ['{"name": 42, "measurementCategory": "weight"}'];
        yield 'an unknown category' => ['{"name": "Rice", "measurementCategory": "length"}'];
        yield 'a body that is not JSON' => ['name=Rice'];
        yield 'no body at all' => [''];
    }
}
