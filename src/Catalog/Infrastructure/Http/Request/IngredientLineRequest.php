<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\Request;

use App\Catalog\Domain\Model\IngredientLine;
use App\Catalog\Domain\Model\IngredientRef;
use App\Catalog\Domain\Model\RefKind;
use App\Shared\Domain\Exception\ValidationException;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Infrastructure\Http\Shape;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One line of a component's or a dish's recipe:
 * {"kind": "product", "refId": "…", "quantity": {"amount": "150", "unit": "g"}},
 * the fields of a line in GET /api/dishes/{id} without the name.
 *
 * Shape only, as described in CreateProductRequest: refId must look like an
 * id; whether it exists is ING-01.
 */
final readonly class IngredientLineRequest
{
    public function __construct(
        public RefKind $kind,
        #[Assert\Regex(Shape::UUID_PATTERN, message: 'This value should be a lowercase UUID.')]
        public string $refId,
        #[Assert\Valid]
        public QuantityRequest $quantity,
    ) {
    }

    /**
     * The typed value a command carries. Called after validation, so the id
     * and the amount are well-formed; the quantity's own rule can still
     * refuse the amount.
     *
     * @throws ValidationException QTY-01
     */
    public function toLine(): IngredientLine
    {
        $ref = match ($this->kind) {
            RefKind::Product => IngredientRef::product(new ProductId($this->refId)),
            RefKind::Component => IngredientRef::component(new ComponentId($this->refId)),
        };

        return new IngredientLine($ref, Quantity::of($this->quantity->amount, $this->quantity->unit));
    }
}
