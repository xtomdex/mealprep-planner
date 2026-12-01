<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\ArrangesThroughBuses;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class PlansTest extends ApiTestCase
{
    use ArrangesThroughBuses;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // A plan cannot start in the past (PLN-01), so "today" is fixed.
        self::mockTime('2026-11-24 09:00:00 UTC');
    }

    public function testACreatedPlanIsAnEmptyDraftOfSevenDaysWithItsOwnUrlAsLocation(): void
    {
        $response = $this->post('/api/plans', ['periodStart' => '2026-11-30']);

        self::assertSame(201, $response->getStatusCode());
        $id = self::field($response, 'id');
        self::assertMatchesRegularExpression(self::UUID, $id);
        self::assertSame('/api/plans/'.$id, $response->headers->get('Location'));
        self::assertSame(
            ['id' => $id, 'periodStart' => '2026-11-30', 'periodEnd' => '2026-12-06', 'status' => 'draft', 'finalizedAt' => null, 'entries' => []],
            self::json($response),
        );
    }

    public function testTheListShowsTheNewestPeriodFirstWithACountInsteadOfEntries(): void
    {
        $dish = $this->existingDish();
        $earlier = self::field($this->post('/api/plans', ['periodStart' => '2026-11-30']), 'id');
        $later = self::field($this->post('/api/plans', ['periodStart' => '2026-12-07']), 'id');
        $this->existingEntry($earlier, '2026-12-01', $dish, 2);

        $response = $this->get('/api/plans');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            ['id' => $later, 'periodStart' => '2026-12-07', 'periodEnd' => '2026-12-13', 'status' => 'draft', 'entryCount' => 0],
            ['id' => $earlier, 'periodStart' => '2026-11-30', 'periodEnd' => '2026-12-06', 'status' => 'draft', 'entryCount' => 1],
        ], self::json($response));
    }

    public function testOnePlanIsReadWithItsEntriesInDayOrder(): void
    {
        $bowl = $this->existingDish('Rice bowl');
        $soup = $this->existingDish('Tomato soup');
        $plan = $this->existingPlan('2026-11-30');
        $wednesday = $this->existingEntry($plan, '2026-12-02', $bowl, 2);
        $monday = $this->existingEntry($plan, '2026-11-30', $soup, 1);

        $response = $this->get('/api/plans/'.$plan);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'id' => $plan,
            'periodStart' => '2026-11-30',
            'periodEnd' => '2026-12-06',
            'status' => 'draft',
            'finalizedAt' => null,
            'entries' => [
                ['id' => $monday, 'day' => '2026-11-30', 'dishId' => $soup, 'portions' => 1],
                ['id' => $wednesday, 'day' => '2026-12-02', 'dishId' => $bowl, 'portions' => 2],
            ],
        ], self::json($response));
    }

    #[DataProvider('malformedBodies')]
    public function testAMalformedPlanIsA400AndStoresNothing(string $body): void
    {
        self::problem($this->send('POST', '/api/plans', $body), 400, '/problems/invalid-request');
        self::assertSame('[]', $this->get('/api/plans')->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'no period start' => ['{}'];
        yield 'a date in another format' => ['{"periodStart": "30.11.2026"}'];
        yield 'a date with a time' => ['{"periodStart": "2026-11-30T00:00:00+00:00"}'];
        yield 'a day that does not exist' => ['{"periodStart": "2026-02-30"}'];
        yield 'a number' => ['{"periodStart": 20261130}'];
        yield 'null' => ['{"periodStart": null}'];
    }

    public function testAMalformedPlanIdIsA404(): void
    {
        self::problem($this->get('/api/plans/next-week'), 404, '/problems/not-found');
    }
}
