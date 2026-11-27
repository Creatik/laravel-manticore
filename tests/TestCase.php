<?php

declare(strict_types=1);

namespace Annexhack\Manticore\Tests;

use Annexhack\Manticore\ManticoreServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [ManticoreServiceProvider::class];
    }
}
