<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Query\GetDish\GetDish;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The route requirement is what makes `new DishId($id)` safe: a path whose
 * id is not a canonical UUID matches no route and is a 404 before this
 * class is called.
 */
#[Route('/api/dishes/{id}', name: 'api_dishes_get', requirements: ['id' => Shape::UUID], methods: ['GET'])]
final readonly class GetDishController
{
    public function __construct(
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        return $this->responder->ok($this->queries->ask(new GetDish(new DishId($id))));
    }
}
