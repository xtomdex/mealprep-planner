<?php

declare(strict_types=1);

namespace App\Tests\Integration\Planning\Persistence;

use App\Catalog\Domain\Model\Dish;
use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Catalog\Domain\Model\Product;
use App\Planning\Domain\Model\MealPlan;
use App\Planning\Domain\Model\MealPlanEntryId;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Domain\Exception\ConflictException;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Shared\Infrastructure\Persistence\DoctrineTransactionalRunner;
use App\Tests\Support\Persistence\MappingTestCase;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\NullLogger;

/**
 * PLN-08: the plan's version column, bumped by every kind of write and
 * compared on every update.
 */
final class MealPlanVersionTest extends MappingTestCase
{
    /**
     * Each kind of write is checked on its own, because only a change to the
     * plan's own row bumps the version; a change to an entry alone would not.
     */
    public function testEveryKindOfWriteBumpsTheVersion(): void
    {
        $dish = $this->storedDish();
        $id = $this->storedPlan();
        self::assertSame(1, $this->version($id));

        $entry = $this->write($id, static fn (MealPlan $plan): MealPlanEntryId => $plan->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-11-30'), $dish, 1, new \DateTimeImmutable()));
        self::assertSame(2, $this->version($id), 'adding an entry');

        $this->write($id, static fn (MealPlan $plan): MealPlanEntryId => $plan->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-11-30'), $dish, 2, new \DateTimeImmutable()));
        self::assertSame(3, $this->version($id), 'merging portions into the entry');

        $this->write($id, static fn (MealPlan $plan) => $plan->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-12-01'), $dish, 1, new \DateTimeImmutable()));
        $this->write($id, static fn (MealPlan $plan) => $plan->removeEntry($entry, new \DateTimeImmutable()));
        self::assertSame(5, $this->version($id), 'removing an entry');

        $this->write($id, static fn (MealPlan $plan) => $plan->finalize(new \DateTimeImmutable()));
        self::assertSame(6, $this->version($id), 'finalizing');
    }

    /**
     * Two requests read the plan with portions = 1. The other one (a second
     * entity manager on the same connection) merges +2 and commits first;
     * this one's +5, based on the stale read, is refused instead of
     * overwriting it.
     */
    public function testAWriteBasedOnAStaleReadIsAConflictAndTheFirstChangeIsKept(): void
    {
        $dish = $this->storedDish();
        $id = $this->storedPlan();
        $this->write($id, static fn (MealPlan $plan) => $plan->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-11-30'), $dish, 1, new \DateTimeImmutable()));

        $mine = $this->em()->find(MealPlan::class, $id);
        self::assertNotNull($mine);
        self::assertCount(1, $mine->entries());

        $other = new EntityManager($this->connection(), $this->em()->getConfiguration());
        $theirs = $other->find(MealPlan::class, $id);
        self::assertNotNull($theirs);
        $theirs->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-11-30'), $dish, 2, new \DateTimeImmutable());
        $other->flush();

        try {
            $this->runner()->run(static fn () => $mine->addEntry(new MealPlanEntryId(self::nextId()), new \DateTimeImmutable('2026-11-30'), $dish, 5, new \DateTimeImmutable()));
            self::fail('The stale write should be refused.');
        } catch (ConflictException $e) {
            self::assertSame('PLN-08', $e->errorCode());
        }

        self::assertSame(3, (int) $this->connection()->fetchOne('SELECT portions FROM planning_meal_plan_entries WHERE meal_plan_id = ?', [$id->value]));
        self::assertSame(3, $this->version($id));
    }

    /**
     * One request per write, as handlers do: load, change, commit.
     *
     * @template T
     *
     * @param callable(MealPlan): T $change
     *
     * @return T
     */
    private function write(MealPlanId $id, callable $change): mixed
    {
        $result = $this->runner()->run(function () use ($id, $change): mixed {
            $plan = $this->em()->find(MealPlan::class, $id);
            self::assertNotNull($plan);

            return $change($plan);
        });
        $this->em()->clear();

        return $result;
    }

    private function version(MealPlanId $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT version FROM planning_meal_plans WHERE id = ?', [$id->value]);
    }

    private function storedPlan(): MealPlanId
    {
        $id = new MealPlanId(self::nextId());
        $this->runner()->run(fn () => $this->em()->persist(MealPlan::create($id, new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-11-25'), new \DateTimeImmutable())));
        $this->em()->clear();

        return $id;
    }

    private function storedDish(): DishId
    {
        $product = new ProductId(self::nextId());
        $dish = new DishId(self::nextId());
        $this->runner()->run(function () use ($product, $dish): void {
            $this->em()->persist(Product::create($product, 'Rice', MeasurementCategory::Weight, new \DateTimeImmutable()));
            $this->em()->flush();
            $this->em()->persist(Dish::create($dish, 'Rice bowl', [new IngredientLine(IngredientRef::product($product), Quantity::of('100', Unit::Gram))], new \DateTimeImmutable()));
        });

        return $dish;
    }

    private function runner(): DoctrineTransactionalRunner
    {
        return new DoctrineTransactionalRunner(self::getContainer()->get(ManagerRegistry::class), self::getContainer()->get('event.bus'), new NullLogger());
    }
}
