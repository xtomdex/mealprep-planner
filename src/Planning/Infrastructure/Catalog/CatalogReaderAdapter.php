<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Catalog;

use App\Catalog\Application\Query\GetComponentBoms\GetComponentBoms;
use App\Catalog\Application\Query\GetDishCompositions\GetDishCompositions;
use App\Catalog\Application\Query\GetProductsByIds\GetProductsByIds;
use App\Catalog\Application\View\ComponentBomView;
use App\Catalog\Application\View\CompositionLineView;
use App\Catalog\Application\View\DishCompositionView;
use App\Catalog\Application\View\ProductView;
use App\Planning\Domain\Catalog\CatalogReader;
use App\Planning\Domain\Catalog\ComponentBom;
use App\Planning\Domain\Catalog\ComponentLine;
use App\Planning\Domain\Catalog\DishComposition;
use App\Planning\Domain\Catalog\ProductInfo;
use App\Planning\Domain\Catalog\ProductLine;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identity\ComponentId;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Shared\Domain\Measurement\Quantity;
use App\Shared\Domain\Measurement\Unit;
use App\Shared\Infrastructure\Persistence\QueryResult;

/**
 * Planning's CatalogReader, answered by Catalog's published batch queries
 * (GetDishCompositions, GetComponentBoms, GetProductsByIds) on the query
 * bus: one query per method call, whatever the number of ids.
 *
 * Through Catalog's application layer, not its repositories: Catalog owns
 * its model, and reading its aggregates from here would tie Planning to
 * every change Catalog makes to them. The views are a contract Catalog
 * publishes for other modules, so Catalog can reshape its aggregates as
 * long as it keeps answering those queries.
 *
 * This class is the anti-corruption layer between the two models. It turns
 * Catalog's "line with a kind" into Planning's separate product and
 * component lines, and rebuilds every quantity with Quantity::of(): the
 * factory runs again on Planning's side of the border, so an amount that
 * arrived as a string is checked (QTY-01) and normalized before Planning
 * computes with it. A kind, unit or category it does not know means the two
 * modules disagree about the contract, which is a bug, not bad input.
 */
final readonly class CatalogReaderAdapter implements CatalogReader
{
    public function __construct(
        private QueryBus $queries,
    ) {
    }

    public function dishCompositions(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $views = QueryResult::listOf(DishCompositionView::class, $this->queries->ask(new GetDishCompositions($ids)));

        return array_map(static function (DishCompositionView $view): DishComposition {
            [$productLines, $componentLines] = self::split($view->lines);

            return new DishComposition(new DishId($view->dishId), $productLines, $componentLines);
        }, $views);
    }

    public function componentBoms(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $views = QueryResult::listOf(ComponentBomView::class, $this->queries->ask(new GetComponentBoms($ids)));

        return array_map(static function (ComponentBomView $view): ComponentBom {
            [$productLines, $componentLines] = self::split($view->lines);

            return new ComponentBom(new ComponentId($view->componentId), $view->name, $view->yieldPortions, $productLines, $componentLines);
        }, $views);
    }

    public function products(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $views = QueryResult::listOf(ProductView::class, $this->queries->ask(new GetProductsByIds($ids)));

        return array_map(static fn (ProductView $view): ProductInfo => new ProductInfo(
            new ProductId($view->id),
            $view->name,
            MeasurementCategory::tryFrom($view->measurementCategory) ?? throw new \LogicException(\sprintf('Catalog sent an unknown measurement category "%s".', $view->measurementCategory)),
        ), $views);
    }

    /**
     * @param list<CompositionLineView> $lines
     *
     * @return array{list<ProductLine>, list<ComponentLine>}
     */
    private static function split(array $lines): array
    {
        $productLines = [];
        $componentLines = [];
        foreach ($lines as $line) {
            $quantity = Quantity::of(
                $line->quantity->amount,
                Unit::tryFrom($line->quantity->unit) ?? throw new \LogicException(\sprintf('Catalog sent an unknown unit "%s".', $line->quantity->unit)),
            );

            match ($line->kind) {
                'product' => $productLines[] = new ProductLine(new ProductId($line->refId), $quantity),
                'component' => $componentLines[] = new ComponentLine(new ComponentId($line->refId), $quantity),
                default => throw new \LogicException(\sprintf('Catalog sent a line of unknown kind "%s".', $line->kind)),
            };
        }

        return [$productLines, $componentLines];
    }
}
