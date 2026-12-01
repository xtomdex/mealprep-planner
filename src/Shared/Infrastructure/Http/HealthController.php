<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * GET /health: can this instance serve requests? It can when its database
 * answers a query, the one dependency every endpoint has.
 *
 * The answer is plain JSON in both cases, not a problem: the health
 * resource itself was read successfully, and a monitor or a load balancer
 * reads the status code (200 or 503) and the checks, nothing else. No
 * authentication, and nothing in the body that is not already public.
 * No-store, so a proxy never answers for a database that is gone.
 */
#[Route('/health', name: 'health', methods: ['GET'])]
final readonly class HealthController
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $database = $this->databaseAnswers();

        return new JsonResponse(
            ['status' => $database ? 'ok' : 'fail', 'checks' => ['database' => $database ? 'ok' : 'fail']],
            $database ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function databaseAnswers(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (DbalException $e) {
            // The body says only "fail"; why (refused, bad credentials, a
            // timeout) is for the operator. A warning, not an error: the
            // requests that need the database will log their own errors.
            $this->logger->warning('Health check: the database does not answer.', ['exception' => $e]);

            return false;
        }
    }
}
