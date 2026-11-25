<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query\GetProductsByIds;

use App\Catalog\Application\View\ProductView;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Shared\Application\Bus\QueryHandler;

final readonly class GetProductsByIdsHandler implements QueryHandler
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    /**
     * @return list<ProductView> only the products that exist, in no particular order
     */
    public function __invoke(GetProductsByIds $query): array
    {
        return array_map(ProductView::of(...), $this->products->findByIds($query->productIds));
    }
}
