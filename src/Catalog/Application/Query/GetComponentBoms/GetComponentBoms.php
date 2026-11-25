<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetComponentBoms;

use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Identity\ComponentId;

/**
 * The bills of materials of many components at once. Part of Catalog's
 * published read API; see GetDishCompositions.
 */
final readonly class GetComponentBoms implements Query
{
    /**
     * @param list<ComponentId> $componentIds
     */
    public function __construct(
        public array $componentIds,
    ) {
    }
}
