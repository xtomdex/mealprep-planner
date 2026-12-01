<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\Http\ApiTestCase;

final class HealthTest extends ApiTestCase
{
    public function testHealthyWhenTheDatabaseAnswers(): void
    {
        $response = $this->get('/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], self::json($response));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /**
     * /health is answered by the error listener too: a wrong method there
     * is a problem like anywhere in the API.
     */
    public function testAWrongMethodIsAProblem(): void
    {
        self::problem($this->post('/health'), 405, '/problems/method-not-allowed');
    }
}
