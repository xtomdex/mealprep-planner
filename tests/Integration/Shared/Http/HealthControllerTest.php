<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Http;

use App\Shared\Infrastructure\Http\HealthController;
use App\Tests\Support\Shared\RecordingLogger;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The failing check, with a real DBAL connection to a port nothing listens
 * on: the same driver and the same exception as a database that is down,
 * without stopping the one the rest of the suite uses. The kernel is not
 * needed for that (the passing check is in HealthTest, over HTTP).
 */
final class HealthControllerTest extends TestCase
{
    public function testUnhealthyWhenTheDatabaseDoesNotAnswer(): void
    {
        $unreachable = DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'app',
            'password' => 'app',
            'dbname' => 'app',
        ]);
        $log = new RecordingLogger();

        $response = new HealthController($unreachable, $log)();

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame(['status' => 'fail', 'checks' => ['database' => 'fail']], json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(LogLevel::WARNING, $log->records()[0]['level'] ?? null, 'the reason is logged for the operator');
        self::assertArrayHasKey('exception', $log->records()[0]['context']);
    }
}
