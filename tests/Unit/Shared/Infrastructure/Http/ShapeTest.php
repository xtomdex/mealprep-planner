<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Http;

use App\Shared\Domain\Decimal\Decimal;
use App\Shared\Infrastructure\Http\Shape;
use App\Tests\Unit\Shared\Domain\Identity\Fixture\SampleId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The HTTP patterns and the domain must agree: a value the HTTP layer lets
 * through and the domain then refuses would be a 500.
 */
final class ShapeTest extends TestCase
{
    #[DataProvider('ids')]
    public function testAnIdPassesExactlyWhenTheDomainAcceptsIt(string $value): void
    {
        self::assertSame(self::accepted(static fn () => new SampleId($value)), 1 === preg_match(Shape::UUID_PATTERN, $value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ids(): iterable
    {
        yield 'canonical' => ['0193a5e0-7b1c-7a3e-9f00-0000000000a1'];
        yield 'all zeros' => ['00000000-0000-0000-0000-000000000000'];
        yield 'uppercase' => ['0193A5E0-7B1C-7A3E-9F00-0000000000A1'];
        yield 'no dashes' => ['0193a5e07b1c7a3e9f000000000000a1'];
        yield 'too short' => ['0193a5e0-7b1c-7a3e-9f00-0000000000a'];
        yield 'a trailing newline' => ["0193a5e0-7b1c-7a3e-9f00-0000000000a1\n"];
        yield 'not an id' => ['rice'];
        yield 'empty' => [''];
    }

    #[DataProvider('decimals')]
    public function testADecimalPassesExactlyWhenTheDomainAcceptsIt(string $value): void
    {
        self::assertSame(self::accepted(static fn () => Decimal::normalize($value)), 1 === preg_match(Shape::DECIMAL_PATTERN, $value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function decimals(): iterable
    {
        yield 'whole' => ['150'];
        yield 'fraction' => ['0.5'];
        yield 'negative' => ['-2'];
        yield 'zero' => ['0'];
        yield 'comma' => ['1,5'];
        yield 'exponent' => ['1e3'];
        yield 'plus sign' => ['+1'];
        yield 'bare fraction' => ['.5'];
        yield 'trailing dot' => ['5.'];
        yield 'spaces' => [' 5 '];
        yield 'word' => ['abc'];
        yield 'empty' => [''];
    }

    /**
     * @param callable(): mixed $build
     */
    private static function accepted(callable $build): bool
    {
        try {
            $build();

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
