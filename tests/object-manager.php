<?php

declare(strict_types=1);

// Gives phpstan-doctrine the real mapping: it then knows which properties
// Doctrine reads and writes (such as MealPlan::$version) and can check DQL.
// Booting the kernel does not connect to the database.

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

(new Dotenv())->bootEnv(__DIR__.'/../.env');

$kernel = new Kernel('dev', true);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
