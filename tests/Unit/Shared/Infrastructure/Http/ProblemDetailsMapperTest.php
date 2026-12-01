<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Http;

use App\Planning\Domain\Exception\MissingCatalogData;
use App\Shared\Domain\Exception\ConflictException;
use App\Shared\Domain\Exception\NotFoundException;
use App\Shared\Domain\Exception\ValidationException;
use App\Shared\Domain\Identity\DishId;
use App\Shared\Infrastructure\Http\ProblemDetails;
use App\Shared\Infrastructure\Http\ProblemDetailsMapper;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Every row of the error table, without a kernel: the mapper is a pure
 * function of the exception, so the exceptions are built by hand the way
 * Symfony and the domain build them.
 */
final class ProblemDetailsMapperTest extends TestCase
{
    public function testViolationsBecomeErrorsWithJsonPointers(): void
    {
        $previous = new ValidationFailedException(null, new ConstraintViolationList([
            self::violation('lines[0].quantity.amount', 'This value should be of type string.'),
            self::violation('name', 'This value should not be blank.'),
            self::violation('', 'This value should be of type array.'),
        ]));

        self::assertSame([
            'type' => '/problems/invalid-request',
            'title' => 'Invalid request',
            'status' => 400,
            'detail' => 'The request does not have the expected shape; see errors.',
            'errors' => [
                ['pointer' => '/lines/0/quantity/amount', 'message' => 'This value should be of type string.'],
                ['pointer' => '/name', 'message' => 'This value should not be blank.'],
                ['pointer' => '', 'message' => 'This value should be of type array.'],
            ],
        ], self::map(new BadRequestHttpException('ignored', $previous))->toArray());
    }

    public function testATypeErrorDoesNotNameAPhpClass(): void
    {
        $previous = new ValidationFailedException(null, new ConstraintViolationList([
            self::violation('lines[0].quantity', 'This value should be of type App\\Catalog\\Infrastructure\\Http\\Request\\QuantityRequest.'),
        ]));

        self::assertSame(
            [['pointer' => '/lines/0/quantity', 'message' => 'This value was of an unexpected type.']],
            self::map(new BadRequestHttpException('', $previous))->extensions['errors'],
        );
    }

    #[DataProvider('propertyPaths')]
    public function testAPropertyPathBecomesAJsonPointer(string $path, string $pointer): void
    {
        $previous = new ValidationFailedException(null, new ConstraintViolationList([self::violation($path, 'm')]));

        self::assertSame([['pointer' => $pointer, 'message' => 'm']], self::map(new BadRequestHttpException('', $previous))->extensions['errors']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function propertyPaths(): iterable
    {
        yield 'the whole body' => ['', ''];
        yield 'a field' => ['periodStart', '/periodStart'];
        yield 'nested' => ['quantity.amount', '/quantity/amount'];
        yield 'two indexes in a row' => ['lines[1][0]', '/lines/1/0'];
        yield '"~" and "/" escaped (RFC 6901)' => ['a~b.c/d', '/a~0b/c~1d'];
    }

    public function testMalformedJsonIsA400AtTheRoot(): void
    {
        $problem = self::map(new BadRequestHttpException('Request payload contains invalid "json" data.', new NotEncodableValueException('Syntax error')));

        self::assertSame(400, $problem->status);
        self::assertSame([['pointer' => '', 'message' => 'The body is not valid JSON.']], $problem->extensions['errors']);
    }

    public function testA400WithoutACauseIsReportedAtTheRoot(): void
    {
        // What #[MapRequestPayload] throws for an empty body.
        $problem = self::map(HttpException::fromStatusCode(400));

        self::assertSame('/problems/invalid-request', $problem->type);
        self::assertSame([['pointer' => '', 'message' => 'The body is missing or cannot be read as the expected object.']], $problem->extensions['errors']);
    }

    public function testADomainNotFoundCarriesResourceAndId(): void
    {
        self::assertSame([
            'type' => '/problems/not-found',
            'title' => 'Resource not found',
            'status' => 404,
            'detail' => 'Dish "0193a5e0-7b1c-7a3e-9f00-0000000000a1" was not found.',
            'resource' => 'Dish',
            'id' => '0193a5e0-7b1c-7a3e-9f00-0000000000a1',
        ], self::map(new NotFoundException('Dish', '0193a5e0-7b1c-7a3e-9f00-0000000000a1'))->toArray());
    }

    public function testAnUnmatchedRouteIsA404WithoutResourceOrId(): void
    {
        self::assertSame([
            'type' => '/problems/not-found',
            'title' => 'Resource not found',
            'status' => 404,
            'detail' => 'Nothing is served at this path.',
        ], self::map(new NotFoundHttpException('No route found for "GET http://localhost/api/dishes/42"'))->toArray());
    }

    public function testAWrongMethodNamesTheAllowedOnes(): void
    {
        self::assertSame([
            'type' => '/problems/method-not-allowed',
            'title' => 'Method not allowed',
            'status' => 405,
            'detail' => 'This path accepts only GET, POST.',
        ], self::map(new MethodNotAllowedHttpException(['GET', 'POST']))->toArray());
    }

    public function testAConflictCarriesItsCode(): void
    {
        self::assertSame([
            'type' => '/problems/conflict',
            'title' => 'Conflict with the current state',
            'status' => 409,
            'detail' => 'A product named "Rice" already exists.',
            'code' => 'PRD-02',
        ], self::map(new ConflictException('PRD-02', 'A product named "Rice" already exists.'))->toArray());
    }

    public function testAnInvariantViolationCarriesCodeAndField(): void
    {
        self::assertSame([
            'type' => '/problems/invariant-violation',
            'title' => 'Business rule violated',
            'status' => 422,
            'detail' => 'A component needs a name.',
            'code' => 'CMP-01',
            'field' => 'name',
        ], self::map(new ValidationException('CMP-01', 'A component needs a name.', 'name'))->toArray());
    }

    public function testAnInvariantViolationWithoutAFieldSaysNull(): void
    {
        $problem = self::map(new ValidationException('PLN-01', 'A plan cannot start in the past.'))->toArray();

        self::assertArrayHasKey('field', $problem, 'the member is always there, so clients need no isset()');
        self::assertNull($problem['field']);
    }

    public function testAnotherClientErrorOfTheFrameworkKeepsItsStatus(): void
    {
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Unsupported Media Type',
            'status' => 415,
            'detail' => 'The request cannot be served as sent.',
        ], self::map(new UnsupportedMediaTypeHttpException('Unsupported format, "txt" must be explicitly listed in "acceptFormat".'))->toArray());
    }

    #[DataProvider('serverFailures')]
    public function testEverythingElseIsA500ThatRevealsNothing(\Throwable $e): void
    {
        $problem = self::map($e);

        self::assertSame([
            'type' => '/problems/internal-error',
            'title' => 'Internal server error',
            'status' => 500,
            'detail' => ProblemDetailsMapper::INTERNAL_ERROR_DETAIL,
        ], $problem->toArray());
        $body = json_encode($problem->toArray(), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('secret', $body);
        self::assertStringNotContainsString($e::class, $body);
    }

    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function serverFailures(): iterable
    {
        yield 'an unknown exception' => [new \RuntimeException('secret')];
        yield 'a LogicException' => [new \LogicException('secret: two handlers')];
        yield 'a catalog integrity violation' => [MissingCatalogData::for('dish', new DishId('0193a5e0-7b1c-7a3e-9f00-0000000000a1'))];
        yield 'an InvalidArgumentException from a domain constructor' => [new \InvalidArgumentException('secret is not a valid id.')];
        yield 'an untranslated DBAL error' => [new UniqueConstraintViolationException(new class('duplicate key value violates unique constraint "secret_pkey"') extends AbstractException {
        }, null)];
        yield 'a PHP error' => [new \TypeError('secret')];
        yield 'a 5xx HttpException' => [new HttpException(503, 'secret')];
    }

    public function testAnExtensionCannotReplaceAStandardMember(): void
    {
        $problem = new ProblemDetails('/problems/conflict', 'Conflict', 409, 'd', ['status' => 200, 'code' => 'X']);

        self::assertSame(['type' => '/problems/conflict', 'title' => 'Conflict', 'status' => 409, 'detail' => 'd', 'code' => 'X'], $problem->toArray());
    }

    private static function map(\Throwable $e): ProblemDetails
    {
        return new ProblemDetailsMapper()->map($e);
    }

    private static function violation(string $path, string $message): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, null);
    }
}
