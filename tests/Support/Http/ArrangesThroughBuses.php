<?php

declare(strict_types=1);

namespace App\Tests\Support\Http;

use App\Catalog\Application\Command\CreateDish\CreateDish;
use App\Catalog\Application\Command\CreateProduct\CreateProduct;
use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Planning\Application\Command\AddMealPlanEntry\AddMealPlanEntry;
use App\Planning\Application\Command\CreateMealPlan\CreateMealPlan;
use App\Planning\Domain\Model\MealPlanEntryId;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Shared\Infrastructure\Identity\SymfonyUuidGenerator;

/**
 * State an HTTP test needs but is not about, created through the command
 * bus: the same writes a request would make, without the requests. The bus
 * is taken from the container on every call, because the test client boots
 * a new kernel for each request.
 */
trait ArrangesThroughBuses
{
    /**
     * A dish of 100 g of one product, both named after the dish.
     *
     * @return string the dish id
     */
    protected function existingDish(string $name = 'Rice bowl'): string
    {
        $product = new ProductId(self::newId());
        $dish = new DishId(self::newId());
        $this->dispatch(new CreateProduct($product, $name.' base', MeasurementCategory::Weight));
        $this->dispatch(new CreateDish($dish, $name, [new IngredientLine(IngredientRef::product($product), Quantity::of('100', Unit::Gram))]));

        return $dish->value;
    }

    /**
     * @return string the plan id
     */
    protected function existingPlan(string $periodStart): string
    {
        $plan = new MealPlanId(self::newId());
        $this->dispatch(new CreateMealPlan($plan, new \DateTimeImmutable($periodStart)));

        return $plan->value;
    }

    /**
     * @return string the id given to the entry (unused if it was merged)
     */
    protected function existingEntry(string $planId, string $day, string $dishId, int $portions): string
    {
        $entry = new MealPlanEntryId(self::newId());
        $this->dispatch(new AddMealPlanEntry(new MealPlanId($planId), $entry, new \DateTimeImmutable($day), new DishId($dishId), $portions));

        return $entry->value;
    }

    protected function dispatch(Command $command): void
    {
        $bus = static::getContainer()->get(CommandBus::class);
        self::assertInstanceOf(CommandBus::class, $bus);
        $bus->dispatch($command);
    }

    protected static function newId(): string
    {
        return (new SymfonyUuidGenerator())->nextId();
    }
}
