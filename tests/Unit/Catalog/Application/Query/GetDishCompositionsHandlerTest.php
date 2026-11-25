<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application\Query;

use App\Catalog\Application\Query\GetDishCompositions\GetDishCompositions;
use App\Catalog\Application\Query\GetDishCompositions\GetDishCompositionsHandler;
use App\Catalog\Application\View\CompositionLineView;
use App\Catalog\Application\View\DishCompositionView;
use App\Catalog\Domain\Model\Dish;
use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Shared\Application\View\QuantityView;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Tests\Support\Catalog\InMemoryDishRepository;
use PHPUnit\Framework\TestCase;

final class GetDishCompositionsHandlerTest extends TestCase
{
    private const string BOWL = '0193a5e0-7b1c-7a3e-9f00-0000000000d1';
    private const string SALAD = '0193a5e0-7b1c-7a3e-9f00-0000000000d2';
    private const string UNKNOWN = '0193a5e0-7b1c-7a3e-9f00-0000000000d9';
    private const string RICE = '0193a5e0-7b1c-7a3e-9f00-0000000000a1';
    private const string SAUCE = '0193a5e0-7b1c-7a3e-9f00-0000000000c1';

    private InMemoryDishRepository $dishes;

    private GetDishCompositionsHandler $handler;

    protected function setUp(): void
    {
        $this->dishes = new InMemoryDishRepository();
        $this->handler = new GetDishCompositionsHandler($this->dishes);
    }

    public function testExistingDishesComeBackWithTheirLinesInOneRepositoryCall(): void
    {
        $this->dishes->add(Dish::create(new DishId(self::BOWL), 'Rice bowl', [
            new IngredientLine(IngredientRef::product(new ProductId(self::RICE)), Quantity::of('150', Unit::Gram)),
            new IngredientLine(IngredientRef::component(new ComponentId(self::SAUCE)), Quantity::of('0.5', Unit::Portion)),
        ], new \DateTimeImmutable()));
        $this->dishes->add(Dish::create(new DishId(self::SALAD), 'Salad', [
            new IngredientLine(IngredientRef::product(new ProductId(self::RICE)), Quantity::of('50', Unit::Gram)),
        ], new \DateTimeImmutable()));

        $views = ($this->handler)(new GetDishCompositions([new DishId(self::BOWL), new DishId(self::UNKNOWN)]));

        self::assertEquals([new DishCompositionView(self::BOWL, [
            new CompositionLineView('product', self::RICE, new QuantityView('150', 'g')),
            new CompositionLineView('component', self::SAUCE, new QuantityView('0.5', 'portion')),
        ])], $views);
        self::assertSame(1, $this->dishes->findByIdsCalls());
    }

    public function testNoIdsGiveNoCompositions(): void
    {
        self::assertSame([], ($this->handler)(new GetDishCompositions([])));
    }
}
