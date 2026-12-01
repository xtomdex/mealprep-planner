<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\Request;

use App\Shared\Domain\Measurement\MeasurementCategory;

/**
 * The body of POST /api/products: {"name": "Rice", "measurementCategory": "weight"}.
 *
 * A request DTO checks the shape of a request and nothing else: every field
 * is there and has the right JSON type, an id looks like an id, a day is a
 * date, a unit or a category is one of the known strings. A request that
 * fails here is a 400, answered before any command exists.
 *
 * Business rules are deliberately absent, even the simple ones: whether a
 * name is empty or too long, or a quantity positive, is an invariant of the
 * domain (PRD-01, QTY-01) and comes back from there as a 422. Repeating a
 * rule here would give it two definitions and two different answers.
 *
 * The enum-typed property is the whole check for a closed list: the
 * serializer turns "weight" into the case, and a string that is not a case
 * is a type error like any other.
 */
final readonly class CreateProductRequest
{
    public function __construct(
        public string $name,
        public MeasurementCategory $measurementCategory,
    ) {
    }
}
