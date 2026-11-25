<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetDishCompositions;

use App\Catalog\Application\View\DishCompositionView;
use App\Catalog\Domain\Repository\DishRepository;
use App\Shared\Application\Bus\QueryHandler;

final readonly class GetDishCompositionsHandler implements QueryHandler
{
    public function __construct(
        private DishRepository $dishes,
    ) {
    }

    /**
     * @return list<DishCompositionView> only the dishes that exist, in no particular order
     */
    public function __invoke(GetDishCompositions $query): array
    {
        return array_map(DishCompositionView::of(...), $this->dishes->findByIds($query->dishIds));
    }
}
