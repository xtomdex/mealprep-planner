<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Query\GetMealPlan\GetMealPlan;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/plans/{id}', name: 'api_plans_get', requirements: ['id' => Shape::UUID], methods: ['GET'])]
final readonly class GetMealPlanController
{
    public function __construct(
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        return $this->responder->ok($this->queries->ask(new GetMealPlan(new MealPlanId($id))));
    }
}
