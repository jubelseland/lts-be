<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $application = require __DIR__ . '/../bootstrap/app.php';
        $application->make(Kernel::class)->bootstrap();

        return $application;
    }
}
