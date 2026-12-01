<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Http\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The body of POST /api/plans: {"periodStart": "2026-11-30"}.
 *
 * Shape only, as every request DTO (see CreateProductRequest in Catalog):
 * the value must be a calendar date written Y-m-d. Whether that date is
 * acceptable (not in the past) is PLN-01.
 */
final readonly class CreateMealPlanRequest
{
    public function __construct(
        #[Assert\Date(message: 'This value should be a date written as Y-m-d.')]
        public string $periodStart,
    ) {
    }

    /**
     * Midnight UTC of that date. The plan keeps only the date, so the zone
     * decides nothing; UTC is the zone the handler takes "today" in.
     */
    public function toPeriodStart(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->periodStart, new \DateTimeZone('UTC'));
    }
}
