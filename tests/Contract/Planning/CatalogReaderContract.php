<?php

declare(strict_types=1);

namespace App\Tests\Contract\Planning;

use App\Planning\Domain\Catalog\CatalogReader;
use App\Planning\Domain\Catalog\ComponentBom;
use App\Planning\Domain\Catalog\ComponentLine;
use App\Planning\Domain\Catalog\DishComposition;
use App\Planning\Domain\Catalog\ProductInfo;
use App\Planning\Domain\Catalog\ProductLine;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Tests\Support\Persistence\RepositoryContract;

/**
 * What every CatalogReader does: the in-memory fake that the decomposer's
 * tests use, and the adapter over Catalog's queries and the database.
 * Arranging differs (the fake is told, the adapter needs a stored catalog),
 * so each subclass implements the given*() methods.
 */
abstract class CatalogReaderContract extends RepositoryContract
{
    abstract protected function reader(): CatalogReader;

    abstract protected function givenProduct(string $id, string $name, MeasurementCategory $category): void;

    /**
     * @param array<string, Quantity> $products   product id => amount per run
     * @param array<string, string>   $components component id => portions per run
     */
    abstract protected function givenComponent(string $id, string $name, int $yieldPortions, array $products, array $components = []): void;

    /**
     * @param array<string, Quantity> $products   product id => amount per portion
     * @param array<string, string>   $components component id => portions per portion
     */
    abstract protected function givenDish(string $id, array $products, array $components = []): void;

    public function testProductsReturnsOnlyTheExistingOnesWithNameAndCategory(): void
    {
        [$rice, $oil] = [self::nextId(), self::nextId()];
        $this->givenProduct($rice, 'Rice', MeasurementCategory::Weight);
        $this->givenProduct($oil, 'Olive oil', MeasurementCategory::Volume);
        $this->flushAndClear();

        $products = $this->reader()->products([new ProductId($oil), new ProductId(self::nextId()), new ProductId($rice)]);

        usort($products, static fn (ProductInfo $a, ProductInfo $b): int => $a->name <=> $b->name);
        self::assertSame(
            [[$oil, 'Olive oil', MeasurementCategory::Volume], [$rice, 'Rice', MeasurementCategory::Weight]],
            array_map(static fn (ProductInfo $p): array => [$p->productId->value, $p->name, $p->category], $products),
        );
    }

    public function testComponentBomsSplitTheLinesAndKeepYieldAndQuantities(): void
    {
        [$tomato, $spices, $sauce] = [self::nextId(), self::nextId(), self::nextId()];
        $this->givenProduct($tomato, 'Tomato', MeasurementCategory::Weight);
        $this->givenComponent($spices, 'Spice mix', 10, [$tomato => Quantity::of('5', Unit::Gram)]);
        $this->givenComponent($sauce, 'Tomato sauce', 4, [$tomato => Quantity::of('0.45', Unit::Kilogram)], [$spices => '0.5']);
        $this->flushAndClear();

        $boms = $this->reader()->componentBoms([new ComponentId($sauce), new ComponentId(self::nextId())]);

        self::assertCount(1, $boms);
        self::assertSame([$sauce, 'Tomato sauce', 4], [$boms[0]->componentId->value, $boms[0]->name, $boms[0]->yieldPortions]);
        self::assertSame([[$tomato, '0.45 kg']], self::productLines($boms[0]));
        self::assertSame([[$spices, '0.5 portion']], self::componentLines($boms[0]));
    }

    public function testDishCompositionsReturnOnlyTheExistingDishesWithTheirLinesSplit(): void
    {
        [$rice, $sauce, $bowl, $plain] = [self::nextId(), self::nextId(), self::nextId(), self::nextId()];
        $this->givenProduct($rice, 'Rice', MeasurementCategory::Weight);
        $this->givenComponent($sauce, 'Tomato sauce', 4, [$rice => Quantity::of('1', Unit::Gram)]);
        $this->givenDish($bowl, [$rice => Quantity::of('150', Unit::Gram)], [$sauce => '1']);
        $this->givenDish($plain, [$rice => Quantity::of('200', Unit::Gram)]);
        $this->flushAndClear();

        $dishes = $this->reader()->dishCompositions([new DishId($plain), new DishId(self::nextId()), new DishId($bowl)]);

        $byId = [];
        foreach ($dishes as $dish) {
            $byId[$dish->dishId->value] = $dish;
        }
        self::assertSame(self::sorted([new DishId($bowl), new DishId($plain)]), self::sorted(array_map(static fn (DishComposition $d): DishId => $d->dishId, $dishes)));
        self::assertSame([[$rice, '150 g']], self::productLines($byId[$bowl]));
        self::assertSame([[$sauce, '1 portion']], self::componentLines($byId[$bowl]));
        self::assertSame([[$rice, '200 g']], self::productLines($byId[$plain]));
        self::assertSame([], self::componentLines($byId[$plain]));
    }

    public function testNoIdsGiveNothing(): void
    {
        self::assertSame([], $this->reader()->dishCompositions([]));
        self::assertSame([], $this->reader()->componentBoms([]));
        self::assertSame([], $this->reader()->products([]));
    }

    /**
     * @return list<array{string, string}>
     */
    private static function productLines(DishComposition|ComponentBom $of): array
    {
        return array_map(static fn (ProductLine $l): array => [$l->productId->value, (string) $l->quantity], $of->productLines);
    }

    /**
     * @return list<array{string, string}>
     */
    private static function componentLines(DishComposition|ComponentBom $of): array
    {
        return array_map(static fn (ComponentLine $l): array => [$l->componentId->value, (string) $l->quantity], $of->componentLines);
    }
}
