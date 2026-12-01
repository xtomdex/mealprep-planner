<?php

declare(strict_types=1);

namespace App\Tests\Functional\Catalog;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\CatalogRequests;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Dishes over HTTP, built the way a client builds them: products, a
 * component made of them, then a dish made of both.
 */
final class DishesTest extends ApiTestCase
{
    use CatalogRequests;

    public function testADishMadeOfAProductAndAComponentIsReadBackWithTheNamesOfItsIngredients(): void
    {
        $rice = $this->product('Rice', 'weight');
        $tomato = $this->product('Tomato', 'weight');
        $sauce = self::field($this->post('/api/components', ['name' => 'Tomato sauce', 'yieldPortions' => 4, 'lines' => [self::line('product', $tomato, '0.45', 'kg')]]), 'id');

        $created = $this->post('/api/dishes', ['name' => 'Rice bowl', 'lines' => [
            self::line('product', $rice, '150', 'g'),
            self::line('component', $sauce, '1', 'portion'),
        ]]);

        self::assertSame(201, $created->getStatusCode());
        $id = self::field($created, 'id');
        self::assertSame('/api/dishes/'.$id, $created->headers->get('Location'));
        $dish = ['id' => $id, 'name' => 'Rice bowl', 'lines' => [
            ['kind' => 'product', 'refId' => $rice, 'refName' => 'Rice', 'quantity' => ['amount' => '150', 'unit' => 'g']],
            ['kind' => 'component', 'refId' => $sauce, 'refName' => 'Tomato sauce', 'quantity' => ['amount' => '1', 'unit' => 'portion']],
        ]];
        self::assertSame($dish, self::json($created));

        $one = $this->get('/api/dishes/'.$id);
        self::assertSame(200, $one->getStatusCode());
        self::assertSame($dish, self::json($one));

        $list = $this->get('/api/dishes');
        self::assertSame(200, $list->getStatusCode());
        self::assertSame([['id' => $id, 'name' => 'Rice bowl', 'lineCount' => 2]], self::json($list));
    }

    /**
     * {id} must be a canonical UUID to match the route at all, so these
     * never reach the controller or the database.
     */
    #[DataProvider('malformedIds')]
    public function testAMalformedDishIdIsA404(string $id): void
    {
        self::problem($this->get('/api/dishes/'.$id), 404, '/problems/not-found');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedIds(): iterable
    {
        yield 'a word' => ['rice-bowl'];
        yield 'a number' => ['42'];
        yield 'an uppercase UUID' => ['0193A5E0-7B1C-7A3E-9F00-0000000000D1'];
        yield 'a UUID with a tail' => ['0193a5e0-7b1c-7a3e-9f00-0000000000d1x'];
    }

    /**
     * %s stands for an existing product id. Each body has one flaw in its
     * shape, so each is a 400 and nothing is stored.
     */
    #[DataProvider('malformedDishes')]
    public function testAMalformedDishIsA400AndStoresNothing(string $body): void
    {
        $rice = $this->product('Rice', 'weight');

        self::problem($this->send('POST', '/api/dishes', \sprintf($body, $rice)), 400, '/problems/invalid-request');
        self::assertSame('[]', $this->get('/api/dishes')->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedDishes(): iterable
    {
        $dish = static fn (string $line): array => ['{"name": "Rice bowl", "lines": ['.$line.']}'];

        yield 'an amount given as a number' => $dish('{"kind": "product", "refId": "%s", "quantity": {"amount": 150, "unit": "g"}}');
        yield 'an amount given as a fraction number' => $dish('{"kind": "product", "refId": "%s", "quantity": {"amount": 0.5, "unit": "kg"}}');
        yield 'an amount that is not a decimal' => $dish('{"kind": "product", "refId": "%s", "quantity": {"amount": "1,5", "unit": "kg"}}');
        yield 'an unknown unit' => $dish('{"kind": "product", "refId": "%s", "quantity": {"amount": "150", "unit": "cup"}}');
        yield 'an unknown kind' => $dish('{"kind": "dish", "refId": "%s", "quantity": {"amount": "150", "unit": "g"}}');
        yield 'a reference that is not an id' => $dish('{"kind": "product", "refId": "%s-rice", "quantity": {"amount": "150", "unit": "g"}}');
        yield 'a line without a quantity' => $dish('{"kind": "product", "refId": "%s"}');
        yield 'a line that is not an object' => $dish('"%s"');
        yield 'lines that are not a list' => ['{"name": "Rice bowl", "lines": "%s"}'];
        yield 'no lines field' => ['{"name": "Rice bowl %s"}'];
    }
}
