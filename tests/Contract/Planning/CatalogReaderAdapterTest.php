<?php

declare(strict_types=1);

namespace App\Tests\Contract\Planning;

use App\Catalog\Domain\Model\Component;
use App\Catalog\Domain\Model\Dish;
use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Catalog\Domain\Model\Product;
use App\Planning\Domain\Catalog\CatalogReader;
use App\Planning\Infrastructure\Catalog\CatalogReaderAdapter;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Tests\Support\Persistence\DoctrineContract;

/**
 * The adapter over Catalog's real query handlers and Doctrine repositories,
 * on PostgreSQL, as the container wires it. The catalog is arranged with
 * the domain factories.
 */
final class CatalogReaderAdapterTest extends CatalogReaderContract
{
    use DoctrineContract;

    /**
     * The container's reader: the adapter on the real query bus, with
     * Catalog's handlers over the Doctrine repositories.
     */
    protected function reader(): CatalogReader
    {
        $reader = self::getContainer()->get(CatalogReader::class);
        self::assertInstanceOf(CatalogReaderAdapter::class, $reader);

        return $reader;
    }

    /**
     * No N+1 through the whole chain: one statement per method, however many
     * ids are asked for and however many lines they have.
     */
    public function testEachMethodCostsOneQueryWhateverTheNumberOfIds(): void
    {
        $products = $components = $dishes = [];
        for ($i = 0; $i < 3; ++$i) {
            $this->givenProduct($products[] = self::nextId(), 'Product '.$i, MeasurementCategory::Weight);
        }
        for ($i = 0; $i < 3; ++$i) {
            $this->givenComponent($components[] = self::nextId(), 'Component '.$i, 2, [$products[0] => Quantity::of('1', Unit::Gram), $products[1] => Quantity::of('2', Unit::Gram)]);
        }
        for ($i = 0; $i < 3; ++$i) {
            $this->givenDish($dishes[] = self::nextId(), [$products[2] => Quantity::of('3', Unit::Gram)], [$components[$i] => '1']);
        }
        $this->flushAndClear();
        $reader = $this->reader();

        self::assertSame(1, $this->queriesOf(static fn () => $reader->dishCompositions(array_map(static fn (string $id): DishId => new DishId($id), $dishes))));
        self::assertSame(1, $this->queriesOf(static fn () => $reader->componentBoms(array_map(static fn (string $id): ComponentId => new ComponentId($id), $components))));
        self::assertSame(1, $this->queriesOf(static fn () => $reader->products(array_map(static fn (string $id): ProductId => new ProductId($id), $products))));
    }

    protected function givenProduct(string $id, string $name, MeasurementCategory $category): void
    {
        $this->entityManager()->persist(Product::create(new ProductId($id), $name, $category, new \DateTimeImmutable()));
        $this->entityManager()->flush();
    }

    protected function givenComponent(string $id, string $name, int $yieldPortions, array $products, array $components = []): void
    {
        $this->entityManager()->persist(Component::create(new ComponentId($id), $name, $yieldPortions, self::lines($products, $components), new \DateTimeImmutable()));
        $this->entityManager()->flush();
    }

    protected function givenDish(string $id, array $products, array $components = []): void
    {
        $this->entityManager()->persist(Dish::create(new DishId($id), 'Dish '.$id, self::lines($products, $components), new \DateTimeImmutable()));
        $this->entityManager()->flush();
    }

    /**
     * Product lines first, then component lines, like the fake keeps them.
     *
     * @param array<string, Quantity> $products
     * @param array<string, string>   $components
     *
     * @return list<IngredientLine>
     */
    private static function lines(array $products, array $components): array
    {
        $lines = [];
        foreach ($products as $id => $quantity) {
            $lines[] = new IngredientLine(IngredientRef::product(new ProductId($id)), $quantity);
        }
        foreach ($components as $id => $portions) {
            $lines[] = new IngredientLine(IngredientRef::component(new ComponentId($id)), Quantity::of($portions, Unit::Portion));
        }

        return $lines;
    }
}
