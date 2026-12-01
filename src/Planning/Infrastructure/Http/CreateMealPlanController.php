<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Command\CreateMealPlan\CreateMealPlan;
use App\Planning\Application\Query\GetMealPlan\GetMealPlan;
use App\Planning\Domain\Model\MealPlanId;
use App\Planning\Infrastructure\Http\Request\CreateMealPlanRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Infrastructure\Http\JsonResponder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Planning's controllers follow the same rules as Catalog's: one class per
 * endpoint, a command built from a request DTO, the id generated before
 * dispatch, the answer read with a query, no base class.
 */
#[Route('/api/plans', name: 'api_plans_create', methods: ['POST'])]
final readonly class CreateMealPlanController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private IdGenerator $ids,
        private JsonResponder $responder,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        CreateMealPlanRequest $request,
    ): JsonResponse {
        $id = new MealPlanId($this->ids->nextId());
        $this->commands->dispatch(new CreateMealPlan($id, $request->toPeriodStart()));

        return $this->responder->created(
            $this->queries->ask(new GetMealPlan($id)),
            $this->urls->generate('api_plans_get', ['id' => $id->value]),
        );
    }
}
