<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\Request;

use App\Shared\Domain\Measurement\Unit;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * {"amount": "150", "unit": "g"}, the same spelling a response uses.
 *
 * The amount is a decimal written as a string. A JSON number is refused
 * with a 400 rather than converted: it has already been a float in the
 * client or in json_decode(), and floats are exactly what the model avoids
 * (0.1 + 0.2 is not 0.3). Whether the amount is positive is QTY-01, the
 * domain's rule, not checked here.
 */
final readonly class QuantityRequest
{
    public function __construct(
        #[Assert\Regex(Shape::DECIMAL_PATTERN, message: 'This value should be a decimal written as a string, like "150" or "0.5".')]
        public string $amount,
        public Unit $unit,
    ) {
    }
}
