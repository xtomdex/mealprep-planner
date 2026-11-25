<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetComponentBoms;

use App\Catalog\Application\View\ComponentBomView;
use App\Catalog\Domain\Repository\ComponentRepository;
use App\Shared\Application\Bus\QueryHandler;

final readonly class GetComponentBomsHandler implements QueryHandler
{
    public function __construct(
        private ComponentRepository $components,
    ) {
    }

    /**
     * @return list<ComponentBomView> only the components that exist, in no particular order
     */
    public function __invoke(GetComponentBoms $query): array
    {
        return array_map(ComponentBomView::of(...), $this->components->findByIds($query->componentIds));
    }
}
