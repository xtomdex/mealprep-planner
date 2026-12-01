<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers every failure under /api (and /health) with problem+json, using
 * ProblemDetailsMapper for the shape. Other paths keep Symfony's default
 * error handling: they are not part of the API contract.
 *
 * It runs before Symfony's ErrorListener (priority 0 for logging, -128 for
 * rendering), and the event stops once it has a response, so for API
 * requests this listener owns both:
 * - rendering, which would otherwise be replaced by Symfony's error page;
 * - logging, which Symfony would do at error or critical level for every
 *   exception, a client's 409 included.
 *
 * Logging: a 5xx is a failure of the service, logged at error level with
 * the exception (message, class and trace are kept for the operator, never
 * shown to the client). A 4xx is not logged: it is a correct answer to a
 * request the client has to change, the body already tells the client
 * everything, and the web server's access log records the status. Logging
 * them would let any client fill the log, and in production
 * fingers_crossed would flush a whole request's buffer for each one.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
final readonly class ProblemDetailsExceptionListener
{
    public function __construct(
        private ProblemDetailsMapper $mapper,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!self::isApi($event->getRequest()->getPathInfo())) {
            return;
        }

        $e = $event->getThrowable();
        $problem = $this->mapper->map($e);

        if ($problem->status >= 500) {
            $this->logger->error(\sprintf('Uncaught %s: "%s"', $e::class, $e->getMessage()), ['exception' => $e]);
        }

        $response = new JsonResponse($problem->toArray(), $problem->status, self::headersOf($e, $problem));
        // Slashes stay readable in types and pointers ("/lines/0", not "\/lines\/0").
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $response->headers->set('Content-Type', 'application/problem+json');

        // Setting a response also stops the event: Symfony's ErrorListener
        // neither logs nor renders this failure again.
        $event->setResponse($response);
    }

    private static function isApi(string $path): bool
    {
        return '/api' === $path || str_starts_with($path, '/api/') || '/health' === $path;
    }

    /**
     * The headers an HttpException carries belong to its status (Allow for
     * a 405): they are kept when the response keeps that status, and
     * dropped when the failure is answered as something else.
     *
     * @return array<mixed>
     */
    private static function headersOf(\Throwable $e, ProblemDetails $problem): array
    {
        if (!$e instanceof HttpExceptionInterface || $e->getStatusCode() !== $problem->status) {
            return [];
        }

        return $e->getHeaders();
    }
}
