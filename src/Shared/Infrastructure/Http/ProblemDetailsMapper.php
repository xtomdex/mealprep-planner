<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\ConflictException;
use App\Shared\Domain\Exception\NotFoundException;
use App\Shared\Domain\Exception\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * The one place that decides how a failure looks to an API client.
 *
 * A pure function of the exception: no request, no container, no logger, so
 * every row of the table is unit-tested without a kernel. The order of the
 * arms is the order of the status codes and must stay so: the generic 4xx
 * arm near the end would otherwise swallow the specific ones.
 *
 * What reaches a client: the domain's messages for 404/409/422 (they are
 * written for clients and name only what the client sent), fixed sentences
 * for everything else. A 500 never carries the exception's message, class
 * or trace, whatever the environment: those go to the log.
 */
final class ProblemDetailsMapper
{
    public const string INTERNAL_ERROR_DETAIL = 'The server failed to process the request. The failure has been logged.';

    public function map(\Throwable $e): ProblemDetails
    {
        $httpStatus = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : null;

        return match (true) {
            Response::HTTP_BAD_REQUEST === $httpStatus => self::invalidRequest($e),
            $e instanceof NotFoundException => new ProblemDetails(
                '/problems/not-found',
                'Resource not found',
                Response::HTTP_NOT_FOUND,
                $e->getMessage(),
                ['resource' => $e->resource(), 'id' => $e->id()],
            ),
            // No route matched, which includes an id that fails its route
            // requirement: there is no resource or id to report.
            Response::HTTP_NOT_FOUND === $httpStatus => new ProblemDetails(
                '/problems/not-found',
                'Resource not found',
                Response::HTTP_NOT_FOUND,
                'Nothing is served at this path.',
            ),
            $e instanceof HttpExceptionInterface && Response::HTTP_METHOD_NOT_ALLOWED === $httpStatus => new ProblemDetails(
                '/problems/method-not-allowed',
                'Method not allowed',
                Response::HTTP_METHOD_NOT_ALLOWED,
                \sprintf('This path accepts only %s.', self::allowed($e)),
            ),
            $e instanceof ConflictException => new ProblemDetails(
                '/problems/conflict',
                'Conflict with the current state',
                Response::HTTP_CONFLICT,
                $e->getMessage(),
                ['code' => $e->errorCode()],
            ),
            // `field` is the domain's name for the input (a hint for a form
            // to highlight), not a JSON Pointer: the domain does not know the
            // request's layout, and a rule may be about a value that several
            // request fields feed. Translating it would tie the domain's
            // vocabulary to one transport.
            $e instanceof ValidationException => new ProblemDetails(
                '/problems/invariant-violation',
                'Business rule violated',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $e->getMessage(),
                ['code' => $e->errorCode(), 'field' => $e->field()],
            ),
            // Any other client error the framework raises on its own (415
            // for a body that is not JSON, 406, ...). RFC 9457 reserves
            // about:blank for "nothing beyond the status code"; the
            // framework's message is not shown, as it was not written for
            // this API's clients.
            null !== $httpStatus && $httpStatus >= 400 && $httpStatus < 500 => new ProblemDetails(
                'about:blank',
                Response::$statusTexts[$httpStatus] ?? 'Client error',
                $httpStatus,
                'The request cannot be served as sent.',
            ),
            default => new ProblemDetails(
                '/problems/internal-error',
                'Internal server error',
                Response::HTTP_INTERNAL_SERVER_ERROR,
                self::INTERNAL_ERROR_DETAIL,
            ),
        };
    }

    /**
     * Request mapping (#[MapRequestPayload]) answers a body it cannot use
     * with a 400 HttpException; what went wrong is in the previous one.
     * Type mismatches arrive as constraint violations too: with a validator
     * installed, Symfony turns each denormalization error into a violation
     * at the field's path.
     */
    private static function invalidRequest(\Throwable $e): ProblemDetails
    {
        $previous = $e->getPrevious();

        $errors = match (true) {
            $previous instanceof ValidationFailedException => array_map(
                static fn (ConstraintViolationInterface $violation): array => [
                    'pointer' => self::pointer($violation->getPropertyPath()),
                    'message' => self::clientMessage((string) $violation->getMessage()),
                ],
                iterator_to_array($previous->getViolations(), false),
            ),
            $previous instanceof NotEncodableValueException => [['pointer' => '', 'message' => 'The body is not valid JSON.']],
            default => [['pointer' => '', 'message' => 'The body is missing or cannot be read as the expected object.']],
        };

        return new ProblemDetails(
            '/problems/invalid-request',
            'Invalid request',
            Response::HTTP_BAD_REQUEST,
            'The request does not have the expected shape; see errors.',
            ['errors' => $errors],
        );
    }

    /**
     * Symfony words a type mismatch with the PHP type it expected, which
     * for an enum or a nested request is a class ("should be of type
     * App\...\QuantityRequest"). Class names are not part of the API, so
     * such a message is replaced with Symfony's own neutral one; the pointer
     * still says which value is wrong.
     */
    private static function clientMessage(string $message): string
    {
        return str_contains($message, '\\') ? 'This value was of an unexpected type.' : $message;
    }

    /**
     * A property path (`lines[0].quantity.amount`) as a JSON Pointer into
     * the body (`/lines/0/quantity/amount`, RFC 6901). The empty path is the
     * whole body, and so is the empty pointer.
     */
    private static function pointer(string $propertyPath): string
    {
        preg_match_all('/\[([^\]]*)\]|([^.\[\]]+)/', $propertyPath, $matches, \PREG_SET_ORDER);

        $pointer = '';
        foreach ($matches as $match) {
            // A trailing group that did not match is absent: group 2 exists
            // only for a name, so its absence means an index in brackets.
            $segment = $match[2] ?? $match[1] ?? '';
            // RFC 6901: "~" and "/" are the pointer's own syntax, escaped in this order.
            $pointer .= '/'.str_replace(['~', '/'], ['~0', '~1'], $segment);
        }

        return $pointer;
    }

    private static function allowed(HttpExceptionInterface $e): string
    {
        $allow = $e->getHeaders()['Allow'] ?? '';

        return \is_string($allow) && '' !== $allow ? $allow : 'other methods';
    }
}
