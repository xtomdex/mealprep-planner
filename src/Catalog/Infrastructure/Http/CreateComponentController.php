<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Command\CreateComponent\CreateComponent;
use App\Catalog\Application\Query\ListComponents\ListComponents;
use App\Catalog\Application\View\ComponentSummaryView;
use App\Catalog\Infrastructure\Http\Request\CreateComponentRequest;
use App\Catalog\Infrastructure\Http\Request\IngredientLineRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Persistence\QueryResult;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * See CreateProductController for what every controller has in common.
 *
 * A component has no GET of its own and no query for one, so the answer is
 * its row of the list, found by id, and Location names the collection. The
 * catalog is small and its lists are not paginated; a query for one
 * component replaces the lookup when a component gets its own URL.
 */
#[Route('/api/components', name: 'api_components_create', methods: ['POST'])]
final readonly class CreateComponentController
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
        CreateComponentRequest $request,
    ): JsonResponse {
        $id = new ComponentId($this->ids->nextId());
        $this->commands->dispatch(new CreateComponent(
            $id,
            $request->name,
            $request->yieldPortions,
            array_map(static fn (IngredientLineRequest $line) => $line->toLine(), $request->lines),
        ));

        $created = array_find(
            QueryResult::listOf(ComponentSummaryView::class, $this->queries->ask(new ListComponents())),
            static fn (ComponentSummaryView $component): bool => $component->id === $id->value,
        );

        return $this->responder->created(
            $created ?? throw new \LogicException(\sprintf('Component %s was created but cannot be read.', $id)),
            $this->urls->generate('api_components_list'),
        );
    }
}
