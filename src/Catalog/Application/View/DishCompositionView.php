<?php

declare(strict_types=1);

namespace App\Catalog\Application\View;

use App\Catalog\Domain\Model\Dish;
use App\Catalog\Domain\Model\DishIngredient;

/**
 * What one portion of a dish is made of, for other modules (see
 * GetDishCompositions).
 */
final readonly class DishCompositionView
{
    /**
     * @param list<CompositionLineView> $lines in position order
     */
    public function __construct(
        public string $dishId,
        public array $lines,
    ) {
    }

    public static function of(Dish $dish): self
    {
        return new self(
            $dish->id()->value,
            array_map(static fn (DishIngredient $line): CompositionLineView => CompositionLineView::of($line->ref(), $line->quantity()), $dish->ingredients()),
        );
    }
}
