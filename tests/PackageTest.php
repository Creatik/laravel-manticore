<?php

declare(strict_types=1);

namespace Creatik\Manticore\Tests;

use Creatik\Manticore\Facades\Manticore;
use Creatik\Manticore\Facades\ManticoreDb;
use Creatik\Manticore\Functions\Arrays;
use Creatik\Manticore\Functions\Cast;
use Creatik\Manticore\Functions\DateTime;
use Creatik\Manticore\Functions\Geo;
use Creatik\Manticore\Functions\Math;
use Creatik\Manticore\Functions\Misc;
use Creatik\Manticore\Functions\Rank;
use Creatik\Manticore\Functions\Strings;
use Creatik\Manticore\Functions\Vector;
use Creatik\Manticore\Http\TokenRequest;
use Creatik\Manticore\ManticoreManager;
use Creatik\Manticore\Query;
use Creatik\Manticore\QueryBuilderManager;
use Creatik\Manticore\Support\TableName;
use Creatik\Manticore\Tests\Fixtures\Catalog;
use Creatik\Manticore\Tests\Fixtures\Product;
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

    public function test_openapi_write_bodies(): void
    {
        $query = Manticore::query('movies');

        $this->assertSame([
            'table' => 'movies',
            'id' => 701,
            'doc' => ['title' => 'old movie'],
        ], $query->insertBody(['title' => 'old movie'], 701));

        $this->assertSame([
            'table' => 'movies',
            'id' => 1,
            'doc' => ['title' => 'updated'],
        ], $query->replaceBody(['title' => 'updated'], 1));

        $this->assertSame([
            'table' => 'movies',
            'doc' => ['rating' => 9],
            'id' => 5,
        ], $query->updateBody(['rating' => 9], 5));

        $delete = $query->match('new movie')->deleteBody();
        $this->assertSame('movies', $delete['table']);
        $this->assertSame('new movie', $delete['query']['bool']['must'][0]['query_string']);

        $this->assertSame([
            'table' => 'movies',
            'query' => 'hel',
        ], $query->autocompleteBody('hel'));
    }

    public function test_math_expressions_compile_into_script_fields(): void
    {
        $this->assertSame('SQRT(weight)', Math::sqrt('weight'));
        $this->assertSame('POW(rating, 2)', Math::pow('rating', 2));
        $this->assertSame('ATAN2(x, 1)', Math::atan('x'));
        $this->assertSame('3.141592653589793', Math::pi());

        $body = Manticore::query('catalog')
            ->expression('boost', Math::sqrt('weight').' * '.Math::abs('rating'))
            ->orderByDesc('boost')
            ->toSearchBody();

        $this->assertSame(
            'SQRT(weight) * ABS(rating)',
            $body['script_fields']['boost']['script']['inline']
        );
        $this->assertSame([['boost' => 'desc']], $body['sort']);
    }

    public function test_ranking_functions_compile_into_search_body(): void
    {
        $this->assertSame('WEIGHT()', Rank::weight());
        $this->assertSame("EXIST('gid', 6)", Rank::exist('gid', 6));
        $this->assertSame('BM25F(1.2, 0.75, {title=10, body=3})', Rank::bm25f(1.2, 0.75, ['title' => 10, 'body' => 3]));
        $this->assertSame('PACKEDFACTORS({json=1})', Rank::packedfactors(['json' => 1]));

        $body = Manticore::query('catalog')
            ->match('колодки')
            ->expression('rank', Rank::bm25a(1.2, 0.75))
            ->ranker('1')
            ->orderByDesc('rank')
            ->toSearchBody();

        $this->assertSame('BM25A(1.2, 0.75)', $body['script_fields']['rank']['script']['inline']);
        $this->assertSame("expr('1')", $body['options']['ranker']);
    }

    public function test_string_geo_and_misc_expressions(): void
    {
        $this->assertSame(
            "CONCAT(TO_STRING(price), ',', title)",
            Strings::concat(Strings::toString('price'), ',', 'title')
        );
        $this->assertSame("REGEX(content, '(?i)box')", Strings::regex('content', '(?i)box'));
        $this->assertSame(
            "SUBSTRING_INDEX(j.coord, ' ', 1)",
            Strings::substringIndex('j.coord', ' ', 1)
        );
        $this->assertSame(
            'LEVENSHTEIN(title, name, {normalize=1, length_delta=6})',
            Strings::levenshtein('title', 'name', ['normalize' => 1, 'length_delta' => 6])
        );
        $this->assertSame(
            'GEODIST(lat, lon, 51.5074, -0.1278, {in=deg, out=km})',
            Geo::distance('lat', 'lon', 51.5074, -0.1278, ['in' => 'deg', 'out' => 'km'])
        );
        $this->assertSame('KNN_DIST()', Misc::knnDist());

        $body = Manticore::query('listings')
            ->expression('dist', Geo::distance('lat', 'lon', 51.5074, -0.1278, ['in' => 'deg', 'out' => 'km']))
            ->where('dist', '<=', 3)
            ->orderBy('dist')
            ->toSearchBody();

        $this->assertSame(
            'GEODIST(lat, lon, 51.5074, -0.1278, {in=deg, out=km})',
            $body['script_fields']['dist']['script']['inline']
        );
        $this->assertSame(['lte' => 3], $body['query']['bool']['must'][0]['range']['dist']);
    }

    public function test_search_clauses_and_write_bodies(): void
    {
        $body = Manticore::query('products')
            ->knn('image_vector', [0.1, 0.2], 5)
            ->whereNull('deleted_at')
            ->whereNotIn('status', [0])
            ->whereNotBetween('price', [1, 2])
            ->join('vendors', 'vendor_id', 'id')
            ->groupBy('brand', 10)
            ->scroll()
            ->forPage(2, 20)
            ->toSearchBody();

        $this->assertSame('image_vector', $body['knn']['field']);
        $this->assertSame(5, $body['knn']['k']);
        $this->assertSame(['deleted_at' => null], $body['knn']['filter']['bool']['must'][0]['equals']);
        $this->assertSame(['status' => [0]], $body['knn']['filter']['bool']['must_not'][0]['in']);
        $this->assertSame(20, $body['limit']);
        $this->assertSame(20, $body['offset']);
        $this->assertTrue($body['options']['scroll']);
        $this->assertSame('brand', $body['aggs']['brand']['terms']['field']);
        $this->assertSame('vendors', $body['join'][0]['table']);

        $bulk = Manticore::query('movies')->bulkBody([
            ['insert' => ['id' => 1, 'doc' => ['title' => 'A']]],
            ['delete' => ['id' => 2]],
        ]);
        $this->assertSame('movies', $bulk[0]['insert']['table']);
        $this->assertSame('movies', $bulk[1]['delete']['table']);
        $this->assertSame(['doc' => ['title' => 'B']], Manticore::query('movies')->updatePartialBody(['title' => 'B']));
        $this->assertSame(
            ['query' => ['percolate' => ['document' => ['title' => 'hello']]]],
            Manticore::query('pq')->percolateBody(['title' => 'hello'])
        );
        $this->assertSame('/token', (new TokenRequest)->getPath());
    }

    public function test_model_casts_and_exists_flag(): void
    {
        $product = Product::newFromArray([
            'price' => '9.5',
            'active' => 1,
            'tags' => '{"a":1}',
        ]);

        $this->assertFalse($product->exists());
        $this->assertSame(9.5, $product->price);
        $this->assertTrue($product->active);
        $this->assertSame(['a' => 1], $product->tags);
        $this->assertSame(1, $product->written()['active']);

        $hit = new ResultHit([
            '_id' => 7,
            '_score' => 1,
            '_source' => ['price' => 1, 'active' => 0, 'tags' => []],
        ]);
        $loaded = Product::newFromHit($hit);
        $this->assertTrue($loaded->exists());
        $this->assertSame(7, $loaded->id);
    }

    public function test_reference_sql_and_expressions(): void
    {
        $query = Manticore::query('products');

        $this->assertSame(
            "CREATE TABLE IF NOT EXISTS `products` (`title` text indexed, `price` float) morphology='stem_en'",
            $query->createTableSql([
                'title' => ['type' => 'text', 'options' => ['indexed']],
                'price' => 'float',
            ], ['morphology' => 'stem_en'], true)
        );
        $this->assertSame('CREATE TABLE `products` LIKE `src` WITH DATA', $query->createTableLikeSql('src', true));
        $this->assertSame('DESCRIBE `products`', $query->describeSql());
        $this->assertSame('ALTER TABLE `products` ADD COLUMN `brand` string', $query->addColumnSql('brand', 'string'));
        $this->assertSame('ALTER TABLE `products` DROP COLUMN `brand`', $query->dropColumnSql('brand'));
        $this->assertSame('ALTER TABLE `products` RENAME `goods`', $query->renameSql('goods'));
        $this->assertSame('DROP TABLE IF EXISTS `products`', $query->dropTableSql(true));
        $this->assertSame('TRUNCATE TABLE `products` WITH RECONFIGURE', $query->truncateSql(true));
        $this->assertSame('FLUSH RAMCHUNK `products`', $query->flushRamchunkSql());
        $this->assertSame('FLUSH TABLE `products`', $query->flushTableSql());
        $this->assertSame('SHOW CREATE TABLE `products`', $query->showCreateSql());
        $this->assertSame('SHOW TABLE `products` STATUS', $query->tableStatusSql());
        $this->assertSame("EXPLAIN QUERY `products` 'колодки'", $query->explainSql('колодки'));
        $this->assertSame("CALL SUGGEST('kolodki', 'products', 5 AS limit)", $query->suggestSql('kolodki', ['limit' => 5]));
        $this->assertSame("CALL QSUGGEST('kolodki', 'products')", $query->qsuggestSql('kolodki'));
        $this->assertSame("CALL KEYWORDS('колодки', 'products', 1 AS stats)", $query->keywordsSql('колодки', ['stats' => 1]));
        $this->assertSame("CALL SNIPPETS('text', 'products', 'колодки')", $query->snippetsSql('text', 'колодки'));
        $this->assertSame("SHOW TABLES LIKE 'prod%'", Manticore::showTablesSql('prod%'));
        $this->assertSame('SHOW VARIABLES', Manticore::variablesSql());
        $this->assertSame('BIGINT(id)', Cast::bigint('id'));
        $this->assertSame('IF(price, 1, 0)', Arrays::ifValue('price', 1, 0));
        $this->assertSame('ALL(x > 0 FOR x IN tags)', Arrays::all('x', 'x > 0', 'tags'));
        $this->assertSame("DATE_FORMAT(created_at, '%Y-%m-%d')", DateTime::dateFormat('created_at', '%Y-%m-%d'));
        $this->assertSame('GEOPOLY2D(1, 2, 3, 4)', Geo::geoPolygon([[1, 2], [3, 4]]));
        $this->assertSame('GROUP_CONCAT(title)', Rank::groupConcat('title'));
        $this->assertSame('HIGHLIGHT()', Rank::highlight());
    }

    public function test_vector_hybrid_and_chat(): void
    {
        $vector = Manticore::query('products')
            ->knn('image_vector', 'red bag', ['ef' => 200, 'rescore' => true, 'prefilter' => false])
            ->where('price', '<', 10)
            ->toSearchBody();
        $this->assertSame('red bag', $vector['knn']['query']);
        $this->assertSame(200, $vector['knn']['ef']);
        $this->assertFalse($vector['knn']['prefilter']);
        $this->assertSame(['lt' => 10], $vector['query']['bool']['must'][0]['range']['price']);

        $hybrid = Manticore::query('products')
            ->match('learning')
            ->knn('vec', [0.1, 0.2], 5, ['name' => 'dense'])
            ->fusion(['rank_constant' => 10, 'weights' => ['query' => 0.7, 'dense' => 0.3]])
            ->toSearchBody();
        $this->assertSame('rrf', $hybrid['options']['fusion_method']);
        $this->assertSame(10, $hybrid['options']['rank_constant']);
        $this->assertSame('dense', $hybrid['knn']['name']);
        $this->assertArrayNotHasKey('filter', $hybrid['knn']);
        $this->assertArrayHasKey('query_string', $hybrid['query']['bool']['must'][0]);

        $shorthand = Manticore::query('products')->hybrid('machine learning', 'vec')->toSearchBody();
        $this->assertSame(['query' => 'machine learning', 'field' => 'vec'], $shorthand['hybrid']);

        $tuned = Manticore::query('products')->fieldWeights(['title' => 10])->fuzzy(true, 2)->toSearchBody();
        $this->assertSame(['title' => 10], $tuned['options']['field_weights']);
        $this->assertSame(1, $tuned['options']['fuzzy']);
        $this->assertSame(2, $tuned['options']['distance']);

        $column = Vector::column([
            'dims' => 4,
            'similarity' => 'cosine',
            'quantization' => '1bit',
        ]);
        $this->assertSame(
            "float_vector knn_type='hnsw' knn_dims='4' hnsw_similarity='cosine' quantization='1bit'",
            $column
        );
        $this->assertStringContainsString('float_vector_array', Vector::arrayColumn([
            'model' => 'Xenova/all-MiniLM-L6-v2',
            'from' => 'title',
            'chunk_strategy' => 'sentence',
        ]));

        $query = Manticore::query('docs');
        $this->assertSame('ALTER TABLE `docs` REBUILD KNN', $query->rebuildKnnSql());
        $this->assertSame('ALTER TABLE `docs` REBUILD EMBEDDINGS `embedding`', $query->rebuildEmbeddingsSql('embedding'));
        $this->assertSame(
            "ALTER TABLE `docs` MODIFY COLUMN `embedding` API_KEY='secret'",
            $query->modifyColumnSql('embedding', ['API_KEY' => 'secret'])
        );
        $this->assertSame(
            ['chat' => ['query' => 'What is vector search?', 'table' => 'docs', 'model_name' => 'assistant']],
            $query->chatBody('What is vector search?', 'assistant')
        );
        $this->assertSame(
            "CALL CHAT('What is vector search?', 'docs', 'assistant')",
            $query->chatSql('What is vector search?', 'assistant')
        );
        $this->assertSame(
            "CREATE CHAT MODEL assistant (model='openai:gpt-4o-mini', retrieval_limit=5)",
            Manticore::createChatModelSql('assistant', ['model' => 'openai:gpt-4o-mini', 'retrieval_limit' => 5])
        );

        $hit = new ResultHit([
            '_id' => 3,
            '_score' => 1,
            '_knn_dist' => 0.25,
            '_source' => ['title' => 'bag'],
        ]);
        $this->assertSame(0.25, Product::newFromHit($hit)->getKnnDistance());
    }

    public function test_optimize_sql_compacts_table(): void
    {
        $query = Manticore::query('rt');

        $this->assertSame('OPTIMIZE TABLE `rt`', $query->optimizeSql());
        $this->assertSame(
            'OPTIMIZE TABLE `rt` OPTION cutoff=4, sync=1',
            $query->optimizeSql(['cutoff' => 4, 'sync' => true])
        );

        config(['manticore.http.connections.default.prefix' => 'dev_']);
        $this->assertSame(
            'OPTIMIZE TABLE `dev_catalog` OPTION sync=1',
            Manticore::query('?catalog')->optimizeSql(['sync' => 1])
        );
    }

    public function test_model_static_forwarding_builds_query(): void
    {
        $body = Catalog::match('pads')->where('show_in_catalog', 1)->toSearchBody();

        $this->assertSame('pads', $body['query']['bool']['must'][0]['query_string']);
        $this->assertSame(['show_in_catalog' => 1], $body['query']['bool']['must'][1]['equals']);
    }
}
