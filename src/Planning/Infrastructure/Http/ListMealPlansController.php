<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Query\ListMealPlans\ListMealPlans;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Http\JsonResponder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/plans', name: 'api_plans_list', methods: ['GET'])]
final readonly class ListMealPlansController
{
    public function __construct(
        private QueryBus $queries,
        private JsonResponder $responder,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        return $this->responder->ok($this->queries->ask(new ListMealPlans()));
    }
}
