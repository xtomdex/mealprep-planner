<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Command\CreateDish\CreateDish;
use App\Catalog\Application\Query\GetDish\GetDish;
use App\Catalog\Infrastructure\Http\Request\CreateDishRequest;
use App\Catalog\Infrastructure\Http\Request\IngredientLineRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Infrastructure\Http\JsonResponder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * See CreateProductController for what every controller has in common. The
 * body is what GET /api/dishes/{id} answers, and Location is that URL.
 */
#[Route('/api/dishes', name: 'api_dishes_create', methods: ['POST'])]
final readonly class CreateDishController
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
        CreateDishRequest $request,
    ): JsonResponse {
        $id = new DishId($this->ids->nextId());
        $this->commands->dispatch(new CreateDish(
            $id,
            $request->name,
            array_map(static fn (IngredientLineRequest $line) => $line->toLine(), $request->lines),
        ));

        return $this->responder->created(
            $this->queries->ask(new GetDish($id)),
            $this->urls->generate('api_dishes_get', ['id' => $id->value]),
        );
    }
}
