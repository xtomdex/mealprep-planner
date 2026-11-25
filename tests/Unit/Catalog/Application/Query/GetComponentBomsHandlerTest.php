<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application\Query;

use App\Catalog\Application\Query\GetComponentBoms\GetComponentBoms;
use App\Catalog\Application\Query\GetComponentBoms\GetComponentBomsHandler;
use App\Catalog\Application\View\ComponentBomView;
use App\Catalog\Application\View\CompositionLineView;
use App\Catalog\Domain\Model\Component;
use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Shared\Application\View\QuantityView;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Tests\Support\Catalog\InMemoryComponentRepository;
use PHPUnit\Framework\TestCase;

final class GetComponentBomsHandlerTest extends TestCase
{
    private const string SAUCE = '0193a5e0-7b1c-7a3e-9f00-0000000000c1';
    private const string SPICES = '0193a5e0-7b1c-7a3e-9f00-0000000000c2';
    private const string UNKNOWN = '0193a5e0-7b1c-7a3e-9f00-0000000000c9';
    private const string TOMATO = '0193a5e0-7b1c-7a3e-9f00-0000000000a2';

    private InMemoryComponentRepository $components;

    private GetComponentBomsHandler $handler;

    protected function setUp(): void
    {
        $this->components = new InMemoryComponentRepository();
        $this->handler = new GetComponentBomsHandler($this->components);
    }

    public function testExistingComponentsComeBackWithYieldAndLinesInOneRepositoryCall(): void
    {
        $this->components->add(Component::create(new ComponentId(self::SPICES), 'Spice mix', 10, [
            new IngredientLine(IngredientRef::product(new ProductId(self::TOMATO)), Quantity::of('5', Unit::Gram)),
        ], new \DateTimeImmutable()));
        $this->components->add(Component::create(new ComponentId(self::SAUCE), 'Tomato sauce', 4, [
            new IngredientLine(IngredientRef::product(new ProductId(self::TOMATO)), Quantity::of('0.45', Unit::Kilogram)),
            new IngredientLine(IngredientRef::component(new ComponentId(self::SPICES)), Quantity::of('1', Unit::Portion)),
        ], new \DateTimeImmutable()));

        $views = ($this->handler)(new GetComponentBoms([new ComponentId(self::UNKNOWN), new ComponentId(self::SAUCE)]));

        self::assertEquals([new ComponentBomView(self::SAUCE, 'Tomato sauce', 4, [
            new CompositionLineView('product', self::TOMATO, new QuantityView('0.45', 'kg')),
            new CompositionLineView('component', self::SPICES, new QuantityView('1', 'portion')),
        ])], $views);
        self::assertSame(1, $this->components->findByIdsCalls());
    }

    public function testNoIdsGiveNoBoms(): void
    {
        self::assertSame([], ($this->handler)(new GetComponentBoms([])));
    }
}
