<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\ArrangesThroughBuses;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class FinalizeTest extends ApiTestCase
{
    use ArrangesThroughBuses;
    use ClockSensitiveTrait;

    private string $plan;

    private string $dish;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-11-24 09:00:00 UTC');

        $this->dish = $this->existingDish();
        $this->plan = $this->existingPlan('2026-11-30');
    }

    public function testFinalizingAnswers200WithThePlanAsFinalized(): void
    {
        $entry = $this->existingEntry($this->plan, '2026-11-30', $this->dish, 2);
        self::mockTime('2026-11-24 12:30:15 UTC');

        $response = $this->post('/api/plans/'.$this->plan.'/finalize');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'id' => $this->plan,
            'periodStart' => '2026-11-30',
            'periodEnd' => '2026-12-06',
            'status' => 'finalized',
            'finalizedAt' => '2026-11-24T12:30:15+00:00',
            'entries' => [['id' => $entry, 'day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]],
        ], self::json($response));
        self::assertSame($response->getContent(), $this->get('/api/plans/'.$this->plan)->getContent());
    }

    public function testFinalizingAPlanWhoseIdIsMalformedIsA404(): void
    {
        self::problem($this->post('/api/plans/next-week/finalize'), 404, '/problems/not-found');
    }
}
