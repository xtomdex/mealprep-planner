<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Turns a view (or a list of views) into a JSON response.
 *
 * Views go through the Symfony Serializer rather than json_encode(): a view
 * holds moments as \DateTimeImmutable, and the serializer is where their
 * one format is configured (config/packages/serializer.yaml). Everything
 * else in a view is already what the JSON shows: public readonly
 * properties, ids and days as strings, amounts as decimal strings.
 *
 * A list is answered as a bare JSON array, without an envelope: there is
 * nothing to put next to it until lists are paginated.
 */
final readonly class JsonResponder
{
    public function __construct(
        private SerializerInterface $serializer,
    ) {
    }

    public function ok(mixed $view): JsonResponse
    {
        return $this->respond($view, Response::HTTP_OK);
    }

    /**
     * @param string $location where the created resource can be read with a GET
     */
    public function created(mixed $view, string $location): JsonResponse
    {
        return $this->respond($view, Response::HTTP_CREATED, ['Location' => $location]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function respond(mixed $view, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse($this->serializer->serialize($view, 'json'), $status, $headers, true);
    }
}
