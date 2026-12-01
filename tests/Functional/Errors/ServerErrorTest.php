<?php

declare(strict_types=1);

namespace App\Tests\Functional\Errors;

use App\Shared\Infrastructure\Http\ProblemDetailsMapper;
use App\Tests\Support\Http\ApiTestCase;
use App\Tests\Support\Http\Controller\FailingController;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A bug answers 500 with a fixed sentence, whether the kernel runs in debug
 * mode or not: debug mode is a developer's comfort and must not change what
 * a client can read. The operator finds the real message in the log.
 */
final class ServerErrorTest extends ApiTestCase
{
    protected function setUp(): void
    {
        // Each test creates its own client, with the debug flag it is about.
    }

    #[DataProvider('debugModes')]
    public function testAnUnexpectedExceptionIsA500ThatRevealsNothing(bool $debug): void
    {
        $this->client = static::createClient(['debug' => $debug]);
        $log = $this->recordLog();

        $response = $this->get('/api/_test/failure');

        self::assertSame([
            'type' => '/problems/internal-error',
            'title' => 'Internal server error',
            'status' => 500,
            'detail' => ProblemDetailsMapper::INTERNAL_ERROR_DETAIL,
        ], self::problem($response, 500, '/problems/internal-error'));
        $body = (string) $response->getContent();
        self::assertStringNotContainsString(FailingController::SECRET, $body);
        self::assertStringNotContainsString('LogicException', $body);
        self::assertStringNotContainsString('FailingController', $body);

        $errors = array_values(array_filter($log->getRecords(), static fn (LogRecord $record): bool => $record->level->isHigherThan(Level::Warning)));
        self::assertCount(1, $errors, 'logged once, by the listener alone');
        self::assertSame(Level::Error, $errors[0]->level);
        self::assertStringContainsString(FailingController::SECRET, $errors[0]->message, 'the operator gets the message');
        self::assertInstanceOf(\LogicException::class, $errors[0]->context['exception'] ?? null, 'and the exception, with its trace');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function debugModes(): iterable
    {
        yield 'debug on (dev, test)' => [true];
        yield 'debug off (prod)' => [false];
    }

    public function testAClientErrorIsNotLogged(): void
    {
        $this->client = static::createClient();
        $log = $this->recordLog();

        self::problem($this->get('/api/dishes/0193a5e0-7b1c-7a3e-9f00-0000000000a1'), 404, '/problems/not-found');

        self::assertSame([], array_filter(
            $log->getRecords(),
            static fn (LogRecord $record): bool => $record->level->isHigherThan(Level::Info) || isset($record->context['exception']),
        ), 'a 4xx is an answer, not a failure: neither the listener nor Symfony logs it');
    }

    public function testAPathOutsideTheApiKeepsSymfonysErrorHandling(): void
    {
        $this->client = static::createClient();

        $response = $this->get('/not-the-api');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringStartsNotWith('application/problem+json', (string) $response->headers->get('Content-Type'));
    }

    /**
     * One handler on the application's logger (where the listener writes)
     * and on the request channel (where Symfony's ErrorListener would), for
     * the coming request. The client reuses the booted kernel for its first
     * request, so the handler is still there when the failure is logged.
     */
    private function recordLog(): TestHandler
    {
        $handler = new TestHandler(Level::Debug);
        foreach (['logger', 'monolog.logger.request'] as $id) {
            $logger = static::getContainer()->get($id);
            self::assertInstanceOf(Logger::class, $logger);
            $logger->pushHandler($handler);
        }

        return $handler;
    }
}
