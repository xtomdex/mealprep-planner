<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Application\Query;

use App\Catalog\Application\Query\GetProductsByIds\GetProductsByIds;
use App\Catalog\Application\Query\GetProductsByIds\GetProductsByIdsHandler;
use App\Catalog\Application\View\ProductView;
use App\Catalog\Domain\Model\Product;
use App\Shared\Domain\Identity\ProductId;
use App\Shared\Domain\Measurement\MeasurementCategory;
use App\Tests\Support\Catalog\InMemoryProductRepository;
use PHPUnit\Framework\TestCase;

final class GetProductsByIdsHandlerTest extends TestCase
{
    private const string RICE = '0193a5e0-7b1c-7a3e-9f00-0000000000a1';
    private const string OIL = '0193a5e0-7b1c-7a3e-9f00-0000000000a3';
    private const string UNKNOWN = '0193a5e0-7b1c-7a3e-9f00-0000000000a9';

    private InMemoryProductRepository $products;

    private GetProductsByIdsHandler $handler;

    protected function setUp(): void
    {
        $this->products = new InMemoryProductRepository();
        $this->handler = new GetProductsByIdsHandler($this->products);
    }

    public function testExistingProductsComeBackInOneRepositoryCall(): void
    {
        $this->products->add(Product::create(new ProductId(self::RICE), 'Rice', MeasurementCategory::Weight, new \DateTimeImmutable()));
        $this->products->add(Product::create(new ProductId(self::OIL), 'Olive oil', MeasurementCategory::Volume, new \DateTimeImmutable()));

        $views = ($this->handler)(new GetProductsByIds([new ProductId(self::OIL), new ProductId(self::UNKNOWN)]));

        self::assertEquals([new ProductView(self::OIL, 'Olive oil', 'volume')], $views);
        self::assertSame(1, $this->products->findByIdsCalls());
    }

    public function testNoIdsGiveNoProducts(): void
    {
        self::assertSame([], ($this->handler)(new GetProductsByIds([])));
    }
}
