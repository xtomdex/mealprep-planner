<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The body of POST /api/components. Shape only (see CreateProductRequest):
 * an empty name, a yield of zero or no lines at all are CMP rules.
 */
final readonly class CreateComponentRequest
{
    /**
     * @param list<IngredientLineRequest> $lines in recipe order
     */
    public function __construct(
        public string $name,
        public int $yieldPortions,
        #[Assert\Valid]
        public array $lines,
    ) {
    }
}
