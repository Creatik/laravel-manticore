<?php

declare(strict_types=1);

namespace Creatik\Manticore\Tests;

use Creatik\Manticore\Facades\Manticore;
use Creatik\Manticore\Facades\ManticoreDb;
use Creatik\Manticore\ManticoreManager;
use Creatik\Manticore\Query;
use Creatik\Manticore\QueryBuilderManager;
use Creatik\Manticore\Support\TableName;
use Creatik\Manticore\Tests\Fixtures\Catalog;
use InvalidArgumentException;
use Manticoresearch\Client;
use Manticoresearch\ResultHit;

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

    public function test_table_prefix_placeholder_resolves(): void
    {
        $this->assertSame('dev_catalog', TableName::resolve('?catalog', 'dev_'));
        $this->assertSame('dev_catalog', TableName::resolve('catalog', 'dev_', true));
        $this->assertSame('catalog', TableName::resolve('catalog', 'dev_'));
    }

    public function test_query_builds_http_search_body(): void
    {
        config(['manticore.http.connections.default.prefix' => 'dev_']);

        $body = Manticore::query('?catalog')
            ->select(['voltagnumber', 'mnfr'])
            ->match('колодки')
            ->where('show_in_catalog', 1)
            ->whereIn('status', [1, 2])
            ->orderByDesc('weight()')
            ->limit(10)
            ->toSearchBody();

        $this->assertSame('dev_catalog', $body['table']);
        $this->assertSame(10, $body['limit']);
        $this->assertSame(['voltagnumber', 'mnfr'], $body['_source']);
        $this->assertSame([['weight()' => 'desc']], $body['sort']);
        $this->assertSame('колодки', $body['query']['bool']['must'][0]['query_string']);
        $this->assertSame(['show_in_catalog' => 1], $body['query']['bool']['must'][1]['equals']);
        $this->assertSame(['status' => [1, 2]], $body['query']['bool']['must'][2]['in']);
    }

    public function test_manticore_db_uses_same_http_query(): void
    {
        $query = ManticoreDb::table('catalog')->match('x')->where('a', 1);

        $this->assertInstanceOf(Query::class, $query);
        $body = $query->toSearchBody();
        $this->assertSame('catalog', $body['table']);
        $this->assertSame('x', $body['query']['bool']['must'][0]['query_string']);
    }

    public function test_raw_where_expression_from_crm(): void
    {
        $body = Manticore::query('catalog')
            ->andWhere('show_in_catalog = 1')
            ->toSearchBody();

        $this->assertSame(['show_in_catalog' => 1], $body['query']['bool']['must'][0]['equals']);
    }

    public function test_model_hydrates_from_hit(): void
    {
        $hit = new ResultHit([
            '_id' => 42,
            '_score' => 1500,
            '_source' => [
                'mnfr' => 'BOSCH',
                'sef' => 'bosch-pads',
            ],
        ]);

        $model = Catalog::newFromHit($hit);

        $this->assertInstanceOf(Catalog::class, $model);
        $this->assertSame(42, $model->id);
        $this->assertSame('BOSCH', $model->mnfr);
        $this->assertSame(1500, $model->score);
        $this->assertSame('BOSCH', $model['mnfr']);
        $this->assertSame(1500, $model->toArray()['_score']);
    }

    public function test_model_query_targets_prefixed_table(): void
    {
        config(['manticore.http.connections.default.prefix' => 'crm_']);

        $body = Catalog::query()->match('колодки')->limit(5)->toSearchBody();

        $this->assertSame('crm_catalog', $body['table']);
        $this->assertSame(5, $body['limit']);
    }

    public function test_model_static_forwarding_builds_query(): void
    {
        $body = Catalog::match('pads')->where('show_in_catalog', 1)->toSearchBody();

        $this->assertSame('pads', $body['query']['bool']['must'][0]['query_string']);
        $this->assertSame(['show_in_catalog' => 1], $body['query']['bool']['must'][1]['equals']);
    }
}
