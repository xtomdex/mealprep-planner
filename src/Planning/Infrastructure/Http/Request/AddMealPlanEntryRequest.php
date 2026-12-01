<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http\Request;

use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The body of POST /api/plans/{id}/entries:
 * {"day": "2026-11-30", "dishId": "…", "portions": 2}.
 *
 * Shape only (see CreateMealPlanRequest): a day inside the plan's period,
 * at least one portion and an existing dish are PLN-02, PLN-03 and PLN-07.
 */
final readonly class AddMealPlanEntryRequest
{
    public function __construct(
        #[Assert\Date(message: 'This value should be a date written as Y-m-d.')]
        public string $day,
        #[Assert\Regex(Shape::UUID_PATTERN, message: 'This value should be a lowercase UUID.')]
        public string $dishId,
        public int $portions,
    ) {
    }

    /**
     * Midnight UTC of that date, as in CreateMealPlanRequest.
     */
    public function toDay(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->day, new \DateTimeZone('UTC'));
    }
}
