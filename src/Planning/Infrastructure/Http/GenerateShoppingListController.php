<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Command\GenerateShoppingList\GenerateShoppingList;
use App\Planning\Application\Query\GetShoppingList\GetShoppingList;
use App\Planning\Application\View\ShoppingListView;
use App\Planning\Domain\Model\MealPlanId;
use App\Planning\Domain\Model\ShoppingListId;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Create-or-replace: a plan has one list (SHL-01), so the first POST
 * creates it (201, with the list's URL as Location) and every later one
 * regenerates it in place (200), keeping its id. The command returns
 * nothing; the list read afterwards is new exactly when it carries the id
 * generated here. The body is the list either way, stale = false.
 *
 * A POST, not a PUT: the client sends no representation of the list, the
 * server computes it from the plan.
 */
#[Route('/api/plans/{id}/shopping-list', name: 'api_plans_shopping_list_generate', requirements: ['id' => Shape::UUID], methods: ['POST'])]
final readonly class GenerateShoppingListController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private IdGenerator $ids,
        private JsonResponder $responder,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        $planId = new MealPlanId($id);
        $newListId = new ShoppingListId($this->ids->nextId());
        $this->commands->dispatch(new GenerateShoppingList($planId, $newListId));

        $list = $this->listOf($planId);

        return $list->id === $newListId->value
            ? $this->responder->created($list, $this->urls->generate('api_plans_shopping_list_get', ['id' => $id]))
            : $this->responder->ok($list);
    }

    private function listOf(MealPlanId $planId): ShoppingListView
    {
        $list = $this->queries->ask(new GetShoppingList($planId));
        if (!$list instanceof ShoppingListView) {
            throw new \LogicException(\sprintf('Expected a ShoppingListView, got %s.', get_debug_type($list)));
        }

        return $list;
    }
}
