<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\ArrangesThroughBuses;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

final class ShoppingListTest extends ApiTestCase
{
    use ArrangesThroughBuses;
    use ClockSensitiveTrait;

    private string $plan;

    private string $dish;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-11-24 09:00:00 UTC');

        // existingDish() is 100 g of "Rice bowl base" per portion.
        $this->dish = $this->existingDish();
        $this->plan = $this->existingPlan('2026-11-30');
        $this->existingEntry($this->plan, '2026-11-30', $this->dish, 2);
    }

    public function testTheFirstGenerationIsA201WithTheListAndItsUrlAsLocation(): void
    {
        $response = $this->post($this->list());

        self::assertSame(201, $response->getStatusCode());
        self::assertSame($this->list(), $response->headers->get('Location'));
        $id = self::field($response, 'id');
        self::assertMatchesRegularExpression(self::UUID, $id);
        self::assertSame([
            'id' => $id,
            'mealPlanId' => $this->plan,
            'generatedAt' => '2026-11-24T09:00:00+00:00',
            'stale' => false,
            'items' => [$this->item('200')],
        ], self::json($response));
    }

    public function testRegeneratingIsA200ThatKeepsTheListIdAndFollowsThePlan(): void
    {
        $id = self::field($this->post($this->list()), 'id');
        self::mockTime('2026-11-24 10:00:00 UTC');
        $this->existingEntry($this->plan, '2026-12-01', $this->dish, 1);

        $response = $this->post($this->list());

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'), 'nothing was created');
        self::assertSame([
            'id' => $id,
            'mealPlanId' => $this->plan,
            'generatedAt' => '2026-11-24T10:00:00+00:00',
            'stale' => false,
            'items' => [$this->item('300')],
        ], self::json($response));
    }

    /**
     * The same steps as the kernel scenario: fresh after generation, stale
     * once an entry is added, fresh again after regenerating.
     */
    public function testTheListIsReadAsStaleOnceThePlanChangesAndFreshAfterRegeneration(): void
    {
        $this->post($this->list());

        $fresh = $this->get($this->list());
        self::assertSame(200, $fresh->getStatusCode());
        self::assertFalse($this->stale($fresh));

        self::mockTime('2026-11-24 10:00:00 UTC');
        $this->post('/api/plans/'.$this->plan.'/entries', ['day' => '2026-12-01', 'dishId' => $this->dish, 'portions' => 1]);

        $stale = $this->get($this->list());
        self::assertSame(200, $stale->getStatusCode());
        self::assertTrue($this->stale($stale));
        self::assertSame([$this->item('200')], $this->items($stale), 'a stale list still shows what it was generated with');

        self::mockTime('2026-11-24 11:00:00 UTC');
        $this->post($this->list());
        self::assertFalse($this->stale($this->get($this->list())));
    }

    public function testAMalformedPlanIdIsA404ForBothMethods(): void
    {
        self::problem($this->get('/api/plans/next-week/shopping-list'), 404, '/problems/not-found');
        self::problem($this->post('/api/plans/next-week/shopping-list'), 404, '/problems/not-found');
    }

    private function list(): string
    {
        return '/api/plans/'.$this->plan.'/shopping-list';
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $grams): array
    {
        $dish = self::json($this->get('/api/dishes/'.$this->dish));
        self::assertIsArray($dish);
        self::assertIsArray($dish['lines']);
        self::assertIsArray($dish['lines'][0]);

        return ['productId' => $dish['lines'][0]['refId'], 'productName' => 'Rice bowl base', 'quantity' => ['amount' => $grams, 'unit' => 'g'], 'position' => 1];
    }

    private function stale(Response $response): bool
    {
        $list = self::json($response);
        self::assertIsArray($list);
        self::assertIsBool($list['stale']);

        return $list['stale'];
    }

    /**
     * @return list<mixed>
     */
    private function items(Response $response): array
    {
        $list = self::json($response);
        self::assertIsArray($list);
        self::assertIsList($list['items']);

        return $list['items'];
    }
}
