<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Command\AddMealPlanEntry\AddMealPlanEntry;
use App\Planning\Application\Query\GetMealPlan\GetMealPlan;
use App\Planning\Application\View\MealPlanEntryView;
use App\Planning\Application\View\MealPlanView;
use App\Planning\Domain\Model\MealPlanEntryId;
use App\Planning\Domain\Model\MealPlanId;
use App\Planning\Infrastructure\Http\Request\AddMealPlanEntryRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Answers 201 when the request made a new entry and 200 when its portions
 * were added to the entry the plan already had for that day and dish
 * (PLN-06). The command returns nothing, so the difference is read
 * afterwards: the entry is found by its natural key (day, dish), and it is
 * new exactly when it carries the id generated here.
 *
 * Either way the body is the entry as it now is. An entry has no GET of its
 * own, so the Location of a new one is the plan it belongs to.
 */
#[Route('/api/plans/{id}/entries', name: 'api_plans_entries_add', requirements: ['id' => Shape::UUID], methods: ['POST'])]
final readonly class AddMealPlanEntryController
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
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        AddMealPlanEntryRequest $request,
    ): JsonResponse {
        $planId = new MealPlanId($id);
        $newEntryId = new MealPlanEntryId($this->ids->nextId());
        $this->commands->dispatch(new AddMealPlanEntry($planId, $newEntryId, $request->toDay(), new DishId($request->dishId), $request->portions));

        $entry = $this->entryFor($planId, $request->day, $request->dishId);

        return $entry->id === $newEntryId->value
            ? $this->responder->created($entry, $this->urls->generate('api_plans_get', ['id' => $id]))
            : $this->responder->ok($entry);
    }

    /**
     * The plan's entry for a day and a dish; there is exactly one after the
     * command succeeded.
     */
    private function entryFor(MealPlanId $planId, string $day, string $dishId): MealPlanEntryView
    {
        $plan = $this->queries->ask(new GetMealPlan($planId));
        if (!$plan instanceof MealPlanView) {
            throw new \LogicException(\sprintf('Expected a MealPlanView, got %s.', get_debug_type($plan)));
        }

        return array_find($plan->entries, static fn (MealPlanEntryView $entry): bool => $entry->day === $day && $entry->dishId === $dishId)
            ?? throw new \LogicException(\sprintf('Plan %s has no entry for %s and dish %s right after one was added.', $planId, $day, $dishId));
    }
}
