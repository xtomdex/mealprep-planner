<?php

declare(strict_types=1);

namespace App\Tests\Contract\Planning;

use App\Planning\Domain\Catalog\CatalogReader;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Tests\Support\Planning\InMemoryCatalogReader;

/**
 * The fake's own extras (call recording) stay in
 * tests/Unit/Support/Planning/InMemoryCatalogReaderTest.
 */
final class InMemoryCatalogReaderContractTest extends CatalogReaderContract
{
    private InMemoryCatalogReader $reader;

    protected function setUp(): void
    {
        $this->reader = new InMemoryCatalogReader();
    }

    protected function reader(): CatalogReader
    {
        return $this->reader;
    }

    protected function givenProduct(string $id, string $name, MeasurementCategory $category): void
    {
        $this->reader->withProduct($id, $name, $category);
    }

    protected function givenComponent(string $id, string $name, int $yieldPortions, array $products, array $components = []): void
    {
        $this->reader->withComponent($id, $name, $yieldPortions, $products, $components);
    }

    protected function givenDish(string $id, array $products, array $components = []): void
    {
        $this->reader->withDish($id, $products, $components);
    }
}
