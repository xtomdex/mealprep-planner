<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http;

use App\Planning\Application\Command\RemoveMealPlanEntry\RemoveMealPlanEntry;
use App\Planning\Domain\Model\MealPlanEntryId;
use App\Planning\Domain\Model\MealPlanId;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * 204 whether the entry was there or not: the command is idempotent, so a
 * repeated DELETE (a retry after a lost response) gets the same answer as
 * the first one.
 */
#[Route(
    '/api/plans/{id}/entries/{entryId}',
    name: 'api_plans_entries_remove',
    requirements: ['id' => Shape::UUID, 'entryId' => Shape::UUID],
    methods: ['DELETE'],
)]
final readonly class RemoveMealPlanEntryController
{
    public function __construct(
        private CommandBus $commands,
    ) {
    }

    public function __invoke(string $id, string $entryId): Response
    {
        $this->commands->dispatch(new RemoveMealPlanEntry(new MealPlanId($id), new MealPlanEntryId($entryId)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
