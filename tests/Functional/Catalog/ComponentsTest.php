<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\CatalogRequests;

final class ComponentsTest extends ApiTestCase
{
    use CatalogRequests;

    public function testACreatedComponentIsAnsweredWithItsListRowAndTheCollectionAsLocation(): void
    {
        $tomato = $this->product('Tomato', 'weight');
        $oil = $this->product('Olive oil', 'volume');

        $response = $this->post('/api/components', ['name' => 'Tomato sauce', 'yieldPortions' => 4, 'lines' => [
            self::line('product', $tomato, '450', 'g'),
            self::line('product', $oil, '20', 'ml'),
        ]]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/api/components', $response->headers->get('Location'));
        $id = self::field($response, 'id');
        $row = ['id' => $id, 'name' => 'Tomato sauce', 'yieldPortions' => 4, 'lineCount' => 2];
        self::assertSame($row, self::json($response));

        $list = $this->get('/api/components');
        self::assertSame(200, $list->getStatusCode());
        self::assertSame([$row], self::json($list));
    }

    public function testAComponentYieldGivenAsAStringIsA400(): void
    {
        $tomato = $this->product('Tomato', 'weight');

        $response = $this->post('/api/components', ['name' => 'Tomato sauce', 'yieldPortions' => '4', 'lines' => [self::line('product', $tomato, '450', 'g')]]);

        self::problem($response, 400, '/problems/invalid-request');
        self::assertSame('[]', $this->get('/api/components')->getContent());
    }
}
