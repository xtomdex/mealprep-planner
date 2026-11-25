<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetDishCompositions;

use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Identity\DishId;

/**
 * The compositions of many dishes at once.
 *
 * This query, GetComponentBoms and GetProductsByIds are Catalog's published
 * read API: they exist for other modules (Planning reads the catalog
 * through them), not for Catalog's own screens. Their views are the
 * contract, so Catalog can reshape its aggregates without breaking a
 * caller. All three take a batch of ids and answer with the ones that
 * exist, in no particular order, with one repository call per query.
 */
final readonly class GetDishCompositions implements Query
{
    /**
     * @param list<DishId> $dishIds
     */
    public function __construct(
        public array $dishIds,
    ) {
    }
}
