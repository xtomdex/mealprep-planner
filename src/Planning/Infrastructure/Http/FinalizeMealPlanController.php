<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Command\FinalizeMealPlan\FinalizeMealPlan;
use App\Planning\Application\Query\GetMealPlan\GetMealPlan;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * An action on a plan rather than a resource of its own, hence a POST to a
 * verb under the plan and a 200 with the plan as it now is. The request has
 * no body: there is nothing to say beyond which plan.
 */
#[Route('/api/plans/{id}/finalize', name: 'api_plans_finalize', requirements: ['id' => Shape::UUID], methods: ['POST'])]
final readonly class FinalizeMealPlanController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        $planId = new MealPlanId($id);
        $this->commands->dispatch(new FinalizeMealPlan($planId));

        return $this->responder->ok($this->queries->ask(new GetMealPlan($planId)));
    }
}
