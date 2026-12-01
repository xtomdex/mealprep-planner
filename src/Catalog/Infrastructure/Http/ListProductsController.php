<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Query\ListProducts\ListProducts;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Http\JsonResponder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/products', name: 'api_products_list', methods: ['GET'])]
final readonly class ListProductsController
{
    public function __construct(
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        return $this->responder->ok($this->queries->ask(new ListProducts()));
    }
}
