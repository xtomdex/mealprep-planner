<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\CatalogRequests;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * The demo's whole path as a client walks it, with nothing arranged behind
 * the API: products → component → dish → plan → entries → shopping list →
 * a change → regenerated list → finalized plan. The same steps and the same
 * final list as PlanToShoppingListTest, which drives the buses directly;
 * here every step is a request, and the ids are the ones the API handed out.
 */
final class PlanToShoppingListOverHttpTest extends ApiTestCase
{
    use CatalogRequests;
    use ClockSensitiveTrait;

    public function testACatalogBecomesAPlanAndAShoppingListThatFollowsThePlan(): void
    {
        self::mockTime('2026-11-24 09:00:00 UTC');

        $tomato = $this->product('Tomato', 'weight');
        $rice = $this->product('Rice', 'weight');
        $oil = $this->product('Olive oil', 'volume');
        $sauce = $this->created($this->post('/api/components', ['name' => 'Tomato sauce', 'yieldPortions' => 4, 'lines' => [
            self::line('product', $tomato, '450', 'g'),
            self::line('product', $oil, '20', 'ml'),
        ]]));
        $bowl = $this->created($this->post('/api/dishes', ['name' => 'Rice bowl', 'lines' => [
            self::line('product', $rice, '150', 'g'),
            self::line('component', $sauce, '1', 'portion'),
        ]]));

        $plan = $this->created($this->post('/api/plans', ['periodStart' => '2026-11-30']));
        $monday = $this->created($this->post('/api/plans/'.$plan.'/entries', ['day' => '2026-11-30', 'dishId' => $bowl, 'portions' => 2]));

        $list = $this->created($this->post('/api/plans/'.$plan.'/shopping-list'));
        self::assertFalse($this->stale($plan), 'fresh right after generation');

        self::mockTime('2026-11-24 10:00:00 UTC');
        $tuesday = $this->created($this->post('/api/plans/'.$plan.'/entries', ['day' => '2026-12-01', 'dishId' => $bowl, 'portions' => 1]));
        self::assertTrue($this->stale($plan), 'the plan changed after the list was generated');

        self::mockTime('2026-11-24 11:00:00 UTC');
        $regenerated = $this->post('/api/plans/'.$plan.'/shopping-list');
        self::assertSame(200, $regenerated->getStatusCode(), 'regenerated, not created');

        self::mockTime('2026-11-24 12:00:00 UTC');
        $finalized = $this->post('/api/plans/'.$plan.'/finalize');
        self::assertSame(200, $finalized->getStatusCode());
        self::assertSame([
            'id' => $plan,
            'periodStart' => '2026-11-30',
            'periodEnd' => '2026-12-06',
            'status' => 'finalized',
            'finalizedAt' => '2026-11-24T12:00:00+00:00',
            'entries' => [
                ['id' => $monday, 'day' => '2026-11-30', 'dishId' => $bowl, 'portions' => 2],
                ['id' => $tuesday, 'day' => '2026-12-01', 'dishId' => $bowl, 'portions' => 1],
            ],
        ], self::json($finalized));
        self::assertSame(
            [['id' => $plan, 'periodStart' => '2026-11-30', 'periodEnd' => '2026-12-06', 'status' => 'finalized', 'entryCount' => 2]],
            self::json($this->get('/api/plans')),
        );

        // Three bowls: 3 × 150 g rice; 3/4 of a sauce batch of 450 g
        // tomatoes and 20 ml oil, i.e. 337.5 g → 338 g and 15 ml. Sorted by
        // name, the regenerated list keeps the id of the first one.
        $final = $this->get('/api/plans/'.$plan.'/shopping-list');
        self::assertSame(200, $final->getStatusCode());
        self::assertSame([
            'id' => $list,
            'mealPlanId' => $plan,
            'generatedAt' => '2026-11-24T11:00:00+00:00',
            'stale' => false,
            'items' => [
                ['productId' => $oil, 'productName' => 'Olive oil', 'quantity' => ['amount' => '15', 'unit' => 'ml'], 'position' => 1],
                ['productId' => $rice, 'productName' => 'Rice', 'quantity' => ['amount' => '450', 'unit' => 'g'], 'position' => 2],
                ['productId' => $tomato, 'productName' => 'Tomato', 'quantity' => ['amount' => '338', 'unit' => 'g'], 'position' => 3],
            ],
        ], self::json($final));
        self::assertSame($final->getContent(), $regenerated->getContent(), 'finalizing does not make the list stale');
    }

    /**
     * Every creating request in the path answers 201; the id comes from its body.
     */
    private function created(Response $response): string
    {
        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

        return self::field($response, 'id');
    }

    private function stale(string $plan): bool
    {
        $list = self::json($this->get('/api/plans/'.$plan.'/shopping-list'));
        self::assertIsArray($list);
        self::assertIsBool($list['stale']);

        return $list['stale'];
    }
}
