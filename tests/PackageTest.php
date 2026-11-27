<?php

declare(strict_types=1);

namespace Creatik\Manticore\Tests;

use Creatik\Manticore\Facades\Manticore;
use Creatik\Manticore\Facades\ManticoreDb;
use Creatik\Manticore\ManticoreManager;
use Creatik\Manticore\QueryBuilder\Builder as BaseBuilder;
use Creatik\Manticore\QueryBuilder\Parser;
use Creatik\Manticore\QueryBuilder\Query;
use Creatik\Manticore\QueryBuilderManager;
use InvalidArgumentException;
use Manticoresearch\Client;
use stdClass;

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

    public function test_http_unknown_connection_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Manticore HTTP connection [missing] is not configured.');

        $this->app->make(ManticoreManager::class)->connection('missing')->client();
    }

    public function test_http_legacy_flat_connection_fallback(): void
    {
        config([
            'manticore.http' => [
                'default' => 'default',
                'connections' => [],
            ],
            'manticore.connection' => [
                'host' => '10.0.0.5',
                'port' => 9308,
                'timeout' => 7,
            ],
        ]);

        $manager = new ManticoreManager($this->app['config']);
        $client = $manager->client();

        $this->assertInstanceOf(Client::class, $client);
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
        $this->assertArrayNotHasKey('http', $builderConfig);
        $this->assertArrayNotHasKey('logging', $builderConfig);
    }

    public function test_mysql_connection_legacy_fallback(): void
    {
        config([
            'manticore.connections' => [],
            'manticore.mysql-connection' => [
                'host' => '127.0.0.1',
                'port' => 9306,
                'prefix' => 'crm_',
            ],
        ]);

        $db = new QueryBuilderManager($this->app['config']);
        $db->configure();

        $builderConfig = BaseBuilder::currentConfig();
        $this->assertSame('crm_', $builderConfig['connections']['default']['prefix']);
        $this->assertSame(9306, $builderConfig['connections']['default']['port']);
    }

    public function test_table_prefix_placeholder_resolves(): void
    {
        $this->assertSame('dev_catalog', Parser::resolveTableName('?catalog', 'dev_'));
        $this->assertSame('dev_catalog', Parser::resolveTableName('catalog', 'dev_', true));
        $this->assertSame('catalog', Parser::resolveTableName('catalog', 'dev_'));
    }

    public function test_query_to_sql_applies_prefix_without_server(): void
    {
        $query = new Query([
            'prefix' => 'dev_',
            'client' => new stdClass(),
        ], '?catalog');

        $sql = $query
            ->select(['voltagnumber', 'mnfr'])
            ->match('колодки')
            ->andWhere('show_in_catalog = 1')
            ->orderByDesc('weight()')
            ->limit(10)
            ->toSql();

        $this->assertSame(
            "SELECT voltagnumber, mnfr FROM dev_catalog WHERE MATCH('колодки') AND (show_in_catalog = 1) ORDER BY weight() DESC LIMIT 10",
            $sql
        );
    }

    public function test_facade_to_sql_stays_lazy_and_supports_where_in(): void
    {
        config(['manticore.connections.default.prefix' => 'dev_']);

        $db = $this->app->make(QueryBuilderManager::class);
        $db->configure();
        $db->forgetConnections();

        $sql = ManticoreDb::table('?catalog')
            ->select(['id', 'mnfr'])
            ->match('колодки')
            ->andWhereIn('status', [1, 2])
            ->limit(5)
            ->toSql();

        $this->assertSame(
            "SELECT id, mnfr FROM dev_catalog WHERE MATCH('колодки') AND ((status IN(1,2))) LIMIT 5",
            $sql
        );
        $this->assertFalse(BaseBuilder::connection()->client()->isConnected());
    }

    public function test_forget_connections_clears_cache(): void
    {
        $db = $this->app->make(QueryBuilderManager::class);
        $db->configure();

        $first = BaseBuilder::connection();
        $db->forgetConnections();
        $second = BaseBuilder::connection();

        $this->assertNotSame($first, $second);
        $this->assertFalse($second->client()->isConnected());
    }
}
