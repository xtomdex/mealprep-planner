<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetProductsByIds;

use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Identity\ProductId;

/**
 * Many products at once. Part of Catalog's published read API; see
 * GetDishCompositions.
 */
final readonly class GetProductsByIds implements Query
{
    /**
     * @param list<ProductId> $productIds
     */
    public function __construct(
        public array $productIds,
    ) {
    }
}
