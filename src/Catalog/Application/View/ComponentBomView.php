<?php

declare(strict_types=1);

namespace App\Catalog\Application\View;

use App\Catalog\Domain\Model\Component;
use App\Catalog\Domain\Model\ComponentIngredient;

/**
 * A component's bill of materials for other modules (see
 * GetDishCompositions): what one run of the recipe uses and how many
 * portions it yields.
 */
final readonly class ComponentBomView
{
    /**
     * @param list<CompositionLineView> $lines in position order, per run of the recipe
     */
    public function __construct(
        public string $componentId,
        public string $name,
        public int $yieldPortions,
        public array $lines,
    ) {
    }

    public static function of(Component $component): self
    {
        return new self(
            $component->id()->value,
            $component->name(),
            $component->yieldPortions(),
            array_map(static fn (ComponentIngredient $line): CompositionLineView => CompositionLineView::of($line->ref(), $line->quantity()), $component->ingredients()),
        );
    }
}
