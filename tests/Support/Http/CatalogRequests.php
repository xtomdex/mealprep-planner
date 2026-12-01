<?php

declare(strict_types=1);

namespace App\Tests\Support\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * Catalog requests that several HTTP tests repeat while arranging.
 */
trait CatalogRequests
{
    /**
     * @param array<string, mixed> $body
     */
    abstract protected function post(string $uri, array $body = []): Response;

    abstract protected static function field(Response $response, string $name): string;

    /**
     * @return string the new product's id
     */
    protected function product(string $name, string $category): string
    {
        return self::field($this->post('/api/products', ['name' => $name, 'measurementCategory' => $category]), 'id');
    }

    /**
     * @return array{kind: string, refId: string, quantity: array{amount: string, unit: string}}
     */
    protected static function line(string $kind, string $refId, string $amount, string $unit): array
    {
        return ['kind' => $kind, 'refId' => $refId, 'quantity' => ['amount' => $amount, 'unit' => $unit]];
    }
}
