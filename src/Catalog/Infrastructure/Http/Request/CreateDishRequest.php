<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The body of POST /api/dishes. Shape only (see CreateProductRequest).
 */
final readonly class CreateDishRequest
{
    /**
     * @param list<IngredientLineRequest> $lines in recipe order
     */
    public function __construct(
        public string $name,
        #[Assert\Valid]
        public array $lines,
    ) {
    }
}
