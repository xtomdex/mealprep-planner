<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * What an id and a decimal look like in a request, for route requirements
 * and request DTOs.
 *
 * The domain accepts exactly these spellings and treats anything else as a
 * bug in its caller (an \InvalidArgumentException, not a domain error). The
 * HTTP layer is that caller, so it checks the spelling before it builds an
 * id or a quantity, and answers 404 (an id in the path) or 400 (a value in
 * the body) itself. The patterns repeat Uuid::PATTERN and Decimal::PATTERN,
 * which are private to the domain; ShapeTest keeps the two in step.
 */
final class Shape
{
    /** Lowercase only, as the domain has one spelling per id. No anchors: routes add their own. */
    public const string UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public const string UUID_PATTERN = '/\A'.self::UUID.'\z/';

    /** Digits with an optional fraction: no exponent, no "+", no bare ".5". The sign is the domain's business. */
    public const string DECIMAL_PATTERN = '/\A-?\d+(\.\d+)?\z/';

    private function __construct()
    {
    }
}
