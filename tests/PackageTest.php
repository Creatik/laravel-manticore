<?php

declare(strict_types=1);

namespace Annexhack\Manticore\Tests;

use Annexhack\Manticore\Facades\Manticore;
use Annexhack\Manticore\Facades\ManticoreDb;
use Annexhack\Manticore\ManticoreManager;
use Annexhack\Manticore\QueryBuilderManager;
use Manticoresearch\Client;
use Annexhack\Manticore\QueryBuilder\Builder as BaseBuilder;

class PackageTest extends TestCase
{
    public function test_config_is_merged(): void
    {
        $this->assertSame('default', config('manticore.defaultConnection'));
        $this->assertSame(9306, config('manticore.connections.default.port'));
        $this->assertSame(9308, config('manticore.http.connections.default.port'));
    }

    public function test_facades_resolve_managers(): void
    {
        $this->assertInstanceOf(ManticoreManager::class, Manticore::getFacadeRoot());
        $this->assertInstanceOf(QueryBuilderManager::class, ManticoreDb::getFacadeRoot());
    }

    public function test_http_client_is_lazy_and_reusable(): void
    {
        $manager = $this->app->make(ManticoreManager::class);

        $this->assertInstanceOf(Client::class, $manager->client());
        $this->assertSame($manager->client(), $manager->client());
    }

    public function test_http_connection_can_override_timeout_or_select_name(): void
    {
        $manager = $this->app->make(ManticoreManager::class);

        $withTimeout = $manager->connection(3);
        $this->assertNotSame($manager, $withTimeout);
        $this->assertInstanceOf(Client::class, $withTimeout->client());

        $named = $manager->connection('default');
        $this->assertNotSame($manager, $named);
        $this->assertInstanceOf(Client::class, $named->client());
    }

    public function test_match_escaping(): void
    {
        $manager = $this->app->make(ManticoreManager::class);

        $this->assertSame('foo\(bar\)', $manager->escapeMatch('foo(bar)'));
    }

    public function test_query_builder_is_configured_automatically(): void
    {
        $db = $this->app->make(QueryBuilderManager::class);
        $db->configure();

        $this->assertSame('default', $db->getDefaultConnection());

        $builderConfig = BaseBuilder::currentConfig();
        $this->assertSame('default', $builderConfig['defaultConnection']);
        $this->assertSame(9306, $builderConfig['connections']['default']['port']);
    }
}
