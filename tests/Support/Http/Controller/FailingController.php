<?php

declare(strict_types=1);

namespace App\Tests\Support\Http\Controller;

use Symfony\Component\Routing\Attribute\Route;

/**
 * A route that fails the way a bug does, so a test can see what a client
 * and the log get from an unexpected exception. Loaded only in the test
 * environment (config/routes.yaml, when@test).
 */
#[Route('/api/_test/failure', name: 'test_failure', methods: ['GET'])]
final class FailingController
{
    public const string SECRET = 'secret-connection-string';

    public function __invoke(): never
    {
        throw new \LogicException(\sprintf('Something internal broke: %s.', self::SECRET));
    }
}
