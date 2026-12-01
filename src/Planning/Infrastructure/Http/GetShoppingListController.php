<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Query\GetShoppingList\GetShoppingList;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The list is addressed through its plan, as everywhere in Planning: a plan
 * has at most one. "stale" tells the client that the plan changed after
 * generatedAt and a POST would give a different list.
 */
#[Route('/api/plans/{id}/shopping-list', name: 'api_plans_shopping_list_get', requirements: ['id' => Shape::UUID], methods: ['GET'])]
final readonly class GetShoppingListController
{
    public function __construct(
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        return $this->responder->ok($this->queries->ask(new GetShoppingList(new MealPlanId($id))));
    }
}
