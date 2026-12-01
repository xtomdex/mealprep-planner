<?php

declare(strict_types=1);

namespace App\Tests\Integration\Planning\Persistence;

use App\Planning\Domain\Model\MealPlan;
use App\Planning\Domain\Model\MealPlanId;
use App\Planning\Domain\Model\ProductRequirement;
use App\Planning\Domain\Model\ShoppingList;
use App\Planning\Domain\Model\ShoppingListId;
use App\Planning\Infrastructure\Persistence\ShoppingListItemsReplacement;
use App\Shared\Domain\Exception\ConflictException;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Shared\Infrastructure\Persistence\DoctrineTransactionalRunner;
use App\Tests\Support\Persistence\MappingTestCase;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\NullLogger;

/**
 * SHL-04: the list's version column, bumped by every regeneration and
 * compared on every update.
 */
final class ShoppingListVersionTest extends MappingTestCase
{
    /**
     * The version moves only when the list's own row is updated; new items
     * alone would not do it. replaceItems() always moves generatedAt, even
     * when the items come out the same, and that is the update.
     */
    public function testEveryRegenerationBumpsTheVersion(): void
    {
        $rice = new ProductId(self::nextId());
        $id = $this->storedList([new ProductRequirement($rice, 'Rice', Quantity::of('450', Unit::Gram))]);
        self::assertSame(1, $this->version($id));

        $this->regenerate($id, [new ProductRequirement($rice, 'Rice', Quantity::of('900', Unit::Gram)), $this->requirement('Tomato', '338')]);
        self::assertSame(2, $this->version($id), 'different items');

        $this->regenerate($id, [new ProductRequirement($rice, 'Rice', Quantity::of('900', Unit::Gram)), $this->requirement('Tomato', '338')]);
        self::assertSame(3, $this->version($id), 'the same items, a later generatedAt');
    }

    /**
     * Two requests read the list. The other one (a second entity manager on
     * the same connection) regenerates it and commits first; this one's
     * regeneration, based on the stale read, is refused, and the list stays
     * exactly as the first request left it.
     */
    public function testARegenerationBasedOnAStaleReadIsAConflictAndTheFirstOneIsKept(): void
    {
        $id = $this->storedList([$this->requirement('Rice', '450')]);

        $mine = $this->em()->find(ShoppingList::class, $id);
        self::assertNotNull($mine);
        self::assertCount(1, $mine->items());

        // The second manager replaces items too, so it needs the listener
        // that makes a replacement storable (ShoppingListItemsReplacement).
        $events = new EventManager();
        $events->addEventListener(Events::preFlush, new ShoppingListItemsReplacement());
        $other = new EntityManager($this->connection(), $this->em()->getConfiguration(), $events);
        $theirs = $other->find(ShoppingList::class, $id);
        self::assertNotNull($theirs);
        $theirs->replaceItems([$this->requirement('Tomato', '338'), $this->requirement('Eggs', '6')], new \DateTimeImmutable('2026-12-01 10:00:00'));
        $other->flush();

        try {
            $this->runner()->run(fn () => $mine->replaceItems([$this->requirement('Olive oil', '15')], new \DateTimeImmutable('2026-12-01 10:00:01')));
            self::fail('The stale regeneration should be refused.');
        } catch (ConflictException $e) {
            self::assertSame('SHL-04', $e->errorCode());
            self::assertSame('The shopping list was regenerated concurrently; retry.', $e->getMessage());
        }

        self::assertSame(2, $this->version($id));
        self::assertSame(
            ['Tomato', 'Eggs'],
            $this->connection()->fetchFirstColumn('SELECT product_name FROM planning_shopping_list_items WHERE shopping_list_id = ? ORDER BY position', [$id->value]),
        );
    }

    /**
     * One request per regeneration, as the handler does: load, replace, commit.
     *
     * @param list<ProductRequirement> $requirements
     */
    private function regenerate(ShoppingListId $id, array $requirements): void
    {
        $this->runner()->run(function () use ($id, $requirements): void {
            $list = $this->em()->find(ShoppingList::class, $id);
            self::assertNotNull($list);
            $list->replaceItems($requirements, new \DateTimeImmutable());
        });
        $this->em()->clear();
    }

    private function version(ShoppingListId $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT version FROM planning_shopping_lists WHERE id = ?', [$id->value]);
    }

    /**
     * @param list<ProductRequirement> $requirements
     */
    private function storedList(array $requirements): ShoppingListId
    {
        $plan = new MealPlanId(self::nextId());
        $id = new ShoppingListId(self::nextId());
        $this->runner()->run(function () use ($plan, $id, $requirements): void {
            $this->em()->persist(MealPlan::create($plan, new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-11-25'), new \DateTimeImmutable()));
            $this->em()->flush();
            $this->em()->persist(ShoppingList::generate($id, $plan, $requirements, new \DateTimeImmutable('2026-12-01 09:00:00')));
        });
        $this->em()->clear();

        return $id;
    }

    private function requirement(string $name, string $amount): ProductRequirement
    {
        return new ProductRequirement(new ProductId(self::nextId()), $name, Quantity::of($amount, Unit::Gram));
    }

    private function runner(): DoctrineTransactionalRunner
    {
        return new DoctrineTransactionalRunner(self::getContainer()->get(ManagerRegistry::class), self::getContainer()->get('event.bus'), new NullLogger());
    }
}
