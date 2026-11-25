<?php

declare(strict_types=1);

namespace App\Catalog\Application\View;

use App\Catalog\Domain\Model\IngredientRef;
use App\Shared\Application\View\QuantityView;
use App\Shared\Domain\Measurement\Quantity;

/**
 * One recipe line as another module sees it: what it uses and how much,
 * without names (a module that needs names asks for the products).
 */
final readonly class CompositionLineView
{
    /**
     * @param string $kind product or component
     */
    public function __construct(
        public string $kind,
        public string $refId,
        public QuantityView $quantity,
    ) {
    }

    public static function of(IngredientRef $ref, Quantity $quantity): self
    {
        $refId = $ref->isProduct() ? $ref->productId()->value : $ref->componentId()->value;

        return new self($ref->kind()->value, $refId, QuantityView::of($quantity));
    }
}
