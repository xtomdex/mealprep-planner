<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http;

use App\Catalog\Application\Command\CreateProduct\CreateProduct;
use App\Catalog\Application\Query\GetProductsByIds\GetProductsByIds;
use App\Catalog\Application\View\ProductView;
use App\Catalog\Infrastructure\Http\Request\CreateProductRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\IdGenerator;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Infrastructure\Http\JsonResponder;
use App\Shared\Infrastructure\Persistence\QueryResult;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Controllers are one class per endpoint and do the same three things:
 * build a command from the request, dispatch it, and answer with what a
 * query returns. They hold no rule and touch no repository.
 *
 * They do not extend AbstractController: everything a controller uses is
 * in its constructor, and nothing comes from a service locator behind a
 * base class.
 *
 * The id is generated here, before dispatch: a command returns nothing, so
 * the caller has to know the id to read the result back.
 *
 * There is no GET for one product, so Location names the collection, the
 * one place where the new product can be read.
 */
#[Route('/api/products', name: 'api_products_create', methods: ['POST'])]
final readonly class CreateProductController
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
        CreateProductRequest $request,
    ): JsonResponse {
        $id = new ProductId($this->ids->nextId());
        $this->commands->dispatch(new CreateProduct($id, $request->name, $request->measurementCategory));

        $created = QueryResult::listOf(ProductView::class, $this->queries->ask(new GetProductsByIds([$id])));

        return $this->responder->created(
            $created[0] ?? throw new \LogicException(\sprintf('Product %s was created but cannot be read.', $id)),
            $this->urls->generate('api_products_list'),
        );
    }
}
