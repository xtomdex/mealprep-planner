<?php

declare(strict_types=1);

namespace App\Tests\Functional\Errors;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\ArrangesThroughBuses;
use App\Tests\Support\Http\CatalogRequests;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The domain refuses a request and the client gets a problem it can act
 * on: the status chosen by the exception's type, the domain's message as
 * detail, and what the exception carries (resource and id, code, field).
 */
final class DomainErrorsTest extends ApiTestCase
{
    use ArrangesThroughBuses;
    use CatalogRequests;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-11-24 09:00:00 UTC');
    }

    public function testAnUnknownDishIsA404NamingResourceAndId(): void
    {
        $id = self::newId();

        self::assertSame([
            'type' => '/problems/not-found',
            'title' => 'Resource not found',
            'status' => 404,
            'detail' => \sprintf('Dish "%s" was not found.', $id),
            'resource' => 'Dish',
            'id' => $id,
        ], self::problem($this->get('/api/dishes/'.$id), 404, '/problems/not-found'));
    }

    public function testADuplicateProductNameIsA409WithItsCode(): void
    {
        $this->product('Rice', 'weight');

        $problem = self::problem($this->post('/api/products', ['name' => 'Rice', 'measurementCategory' => 'weight']), 409, '/problems/conflict');

        self::assertSame('PRD-02', $problem['code']);
        self::assertCount(1, self::json($this->get('/api/products')), 'nothing stored');
    }

    public function testAComponentWithAnEmptyNameIsA422WithCodeAndField(): void
    {
        $tomato = $this->product('Tomato', 'weight');

        $problem = self::problem($this->post('/api/components', [
            'name' => '  ',
            'yieldPortions' => 4,
            'lines' => [self::line('product', $tomato, '450', 'g')],
        ]), 422, '/problems/invariant-violation');

        self::assertSame('CMP-01', $problem['code']);
        self::assertSame('name', $problem['field']);
    }

    public function testAPlanStartingYesterdayIsA422WithCodeAndField(): void
    {
        $problem = self::problem($this->post('/api/plans', ['periodStart' => '2026-11-23']), 422, '/problems/invariant-violation');

        self::assertSame('PLN-01', $problem['code']);
        self::assertSame('periodStart', $problem['field']);
        self::assertSame('A plan cannot start in the past: 2026-11-23 is before 2026-11-24.', $problem['detail']);
    }

    public function testAddingAnEntryToAFinalizedPlanIsA409(): void
    {
        $dish = $this->existingDish();
        $plan = $this->existingPlan('2026-11-30');
        $this->existingEntry($plan, '2026-11-30', $dish, 1);
        self::assertSame(200, $this->post('/api/plans/'.$plan.'/finalize')->getStatusCode());

        $problem = self::problem(
            $this->post('/api/plans/'.$plan.'/entries', ['day' => '2026-12-01', 'dishId' => $dish, 'portions' => 1]),
            409,
            '/problems/conflict',
        );

        self::assertSame('PLN-04', $problem['code']);
    }

    public function testFinalizingAnEmptyPlanIsA409(): void
    {
        $plan = $this->existingPlan('2026-11-30');

        $problem = self::problem($this->post('/api/plans/'.$plan.'/finalize'), 409, '/problems/conflict');

        self::assertSame('PLN-05', $problem['code']);
        self::assertSame(\sprintf('Meal plan %s has no entries and cannot be finalized.', $plan), $problem['detail']);
    }
}
