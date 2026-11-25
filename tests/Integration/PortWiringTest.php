<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Catalog\Domain\Repository\ComponentRepository;
use App\Catalog\Domain\Repository\DishRepository;
use App\Catalog\Domain\Repository\ProductRepository;
use App\Catalog\Infrastructure\Persistence\DoctrineComponentRepository;
use App\Catalog\Infrastructure\Persistence\DoctrineDishRepository;
use App\Catalog\Infrastructure\Persistence\DoctrineProductRepository;
use App\Planning\Domain\Catalog\CatalogReader;
use App\Planning\Domain\Repository\MealPlanRepository;
use App\Planning\Domain\Repository\ShoppingListRepository;
use App\Planning\Infrastructure\Catalog\CatalogReaderAdapter;
use App\Planning\Infrastructure\Persistence\DoctrineMealPlanRepository;
use App\Planning\Infrastructure\Persistence\DoctrineShoppingListRepository;
use App\Shared\Application\TransactionalRunner;
use App\Shared\Infrastructure\Persistence\DoctrineTransactionalRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The test container wires every port to the implementation production
 * uses, so kernel tests exercise the real code; a fake appears only where a
 * test builds one with `new`.
 */
final class PortWiringTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function ports(): iterable
    {
        yield 'products' => [ProductRepository::class, DoctrineProductRepository::class];
        yield 'components' => [ComponentRepository::class, DoctrineComponentRepository::class];
        yield 'dishes' => [DishRepository::class, DoctrineDishRepository::class];
        yield 'meal plans' => [MealPlanRepository::class, DoctrineMealPlanRepository::class];
        yield 'shopping lists' => [ShoppingListRepository::class, DoctrineShoppingListRepository::class];
        yield 'catalog reader' => [CatalogReader::class, CatalogReaderAdapter::class];
        yield 'transactions' => [TransactionalRunner::class, DoctrineTransactionalRunner::class];
    }

    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testThePortIsTheRealImplementation(string $port, string $implementation): void
    {
        self::assertInstanceOf($implementation, self::getContainer()->get($port));
    }
}
