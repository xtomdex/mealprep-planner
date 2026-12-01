<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning;

use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\ArrangesThroughBuses;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class EntriesTest extends ApiTestCase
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

    public function testANewEntryIsA201WithTheEntryAndThePlanAsLocation(): void
    {
        $response = $this->post($this->entries(), ['day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/api/plans/'.$this->plan, $response->headers->get('Location'));
        $id = self::field($response, 'id');
        self::assertSame(['id' => $id, 'day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2], self::json($response));
        self::assertSame([['id' => $id, 'day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]], $this->planEntries());
    }

    /**
     * PLN-06 over HTTP: the same day and dish again is not a second entry.
     */
    public function testTheSameDayAndDishAgainIsA200WithTheExistingEntryAndTheSummedPortions(): void
    {
        $existing = self::field($this->post($this->entries(), ['day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]), 'id');

        $response = $this->post($this->entries(), ['day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 3]);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'), 'nothing was created');
        self::assertSame(['id' => $existing, 'day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 5], self::json($response));
        self::assertCount(1, $this->planEntries());
    }

    public function testTheSameDishOnAnotherDayIsANewEntry(): void
    {
        $this->post($this->entries(), ['day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]);

        $response = $this->post($this->entries(), ['day' => '2026-12-01', 'dishId' => $this->dish, 'portions' => 1]);

        self::assertSame(201, $response->getStatusCode());
        self::assertCount(2, $this->planEntries());
    }

    #[DataProvider('malformedEntries')]
    public function testAMalformedEntryIsA400AndLeavesThePlanAlone(string $body): void
    {
        self::problem($this->send('POST', $this->entries(), \sprintf($body, $this->dish)), 400, '/problems/invalid-request');
        self::assertSame([], $this->planEntries());
    }

    /**
     * %s stands for an existing dish id.
     *
     * @return iterable<string, array{string}>
     */
    public static function malformedEntries(): iterable
    {
        yield 'a day that is not a date' => ['{"day": "monday", "dishId": "%s", "portions": 2}'];
        yield 'no day' => ['{"dishId": "%s", "portions": 2}'];
        yield 'a dish that is not an id' => ['{"day": "2026-11-30", "dishId": "%s-bowl", "portions": 2}'];
        yield 'portions given as a string' => ['{"day": "2026-11-30", "dishId": "%s", "portions": "2"}'];
        yield 'no portions' => ['{"day": "2026-11-30", "dishId": "%s"}'];
    }

    /**
     * A 400 like the cases above, with one wrinkle in how Symfony gets there.
     * The serializer records the type error, then still builds the request
     * object from the raw values to hand it to the exception, and PHP
     * converts 1.5 to the int property with a deprecation. The object is
     * thrown away and the answer is right, so the deprecation is expected
     * here, by its exact message; if PHP turns it into a TypeError, the
     * serializer already catches that and the answer stays a 400.
     */
    #[IgnoreDeprecations('^Implicit conversion from float 1\.5 to int loses precision$')]
    public function testPortionsGivenAsAFractionAreA400(): void
    {
        $response = $this->send('POST', $this->entries(), \sprintf('{"day": "2026-11-30", "dishId": "%s", "portions": 1.5}', $this->dish));

        self::problem($response, 400, '/problems/invalid-request');
        self::assertSame([], $this->planEntries());
    }

    public function testRemovingAnEntryIsA204AndSoIsRemovingItAgain(): void
    {
        $kept = $this->existingEntry($this->plan, '2026-11-30', $this->dish, 2);
        $removed = $this->existingEntry($this->plan, '2026-12-01', $this->dish, 1);

        $first = $this->send('DELETE', $this->entries().'/'.$removed);
        self::assertSame(204, $first->getStatusCode());
        self::assertSame('', $first->getContent());
        self::assertSame([['id' => $kept, 'day' => '2026-11-30', 'dishId' => $this->dish, 'portions' => 2]], $this->planEntries());

        $again = $this->send('DELETE', $this->entries().'/'.$removed);
        self::assertSame(204, $again->getStatusCode(), 'idempotent: the entry is gone either way');
        self::assertCount(1, $this->planEntries());
    }

    #[DataProvider('malformedPaths')]
    public function testAMalformedIdInThePathIsA404(string $method, string $path): void
    {
        self::problem($this->send($method, \sprintf($path, $this->plan)), 404, '/problems/not-found');
    }

    /**
     * %s stands for an existing plan id.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function malformedPaths(): iterable
    {
        yield 'entries of a plan that is not an id' => ['POST', '/api/plans/next-week/entries'];
        yield 'an entry that is not an id' => ['DELETE', '/api/plans/%s/entries/first'];
    }

    private function entries(): string
    {
        return '/api/plans/'.$this->plan.'/entries';
    }

    /**
     * @return list<mixed>
     */
    private function planEntries(): array
    {
        $plan = self::json($this->get('/api/plans/'.$this->plan));
        self::assertIsArray($plan);
        self::assertIsList($plan['entries']);

        return $plan['entries'];
    }
}
