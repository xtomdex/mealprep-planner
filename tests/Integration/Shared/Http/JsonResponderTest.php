<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Http;

use App\Planning\Application\View\MealPlanView;
use App\Planning\Application\View\ShoppingItemView;
use App\Planning\Application\View\ShoppingListView;
use App\Shared\Application\View\QuantityView;
use App\Shared\Infrastructure\Http\JsonResponder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * The JSON contract that is configuration rather than code: how the real
 * serializer, as the container builds it, writes a view.
 */
final class JsonResponderTest extends KernelTestCase
{
    /**
     * A moment that arrives with another offset and microseconds leaves in
     * the one format of the API: UTC, to the second.
     */
    public function testAMomentIsWrittenAsRfc3339InUtcToTheSecond(): void
    {
        $view = new ShoppingListView('list-id', 'plan-id', new \DateTimeImmutable('2026-11-24 14:30:15.987654+02:00'), false, []);

        $response = $this->responder()->ok($view);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('{"id":"list-id","mealPlanId":"plan-id","generatedAt":"2026-11-24T12:30:15+00:00","stale":false,"items":[]}', $response->getContent());
    }

    public function testAnAmountStaysAStringAndAMissingMomentIsNull(): void
    {
        $item = new ShoppingItemView('product-id', 'Rice', new QuantityView('450', 'g'), 1);
        $plan = new MealPlanView('plan-id', '2026-11-30', '2026-12-06', 'draft', null, []);

        self::assertSame('{"productId":"product-id","productName":"Rice","quantity":{"amount":"450","unit":"g"},"position":1}', $this->responder()->ok($item)->getContent());
        self::assertSame('{"id":"plan-id","periodStart":"2026-11-30","periodEnd":"2026-12-06","status":"draft","finalizedAt":null,"entries":[]}', $this->responder()->ok($plan)->getContent());
    }

    public function testAListIsABareArrayAndACreatedResourceCarriesItsLocation(): void
    {
        $response = $this->responder()->created([new QuantityView('1', 'kg'), new QuantityView('0.5', 'l')], '/api/somewhere');

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/api/somewhere', $response->headers->get('Location'));
        self::assertSame('[{"amount":"1","unit":"kg"},{"amount":"0.5","unit":"l"}]', $response->getContent());
    }

    private function responder(): JsonResponder
    {
        $serializer = self::getContainer()->get('serializer');
        self::assertInstanceOf(SerializerInterface::class, $serializer);

        return new JsonResponder($serializer);
    }
}
