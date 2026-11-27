<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Creatik\Manticore\QueryBuilder\Builder as BaseBuilder;
use Creatik\Manticore\QueryBuilder\Connection;
use Creatik\Manticore\QueryBuilder\Query;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Psr\Log\LoggerInterface;

/**
 * Laravel glue for the built-in query builder.
 *
 * The upstream builder keeps connections in static state, so this manager
 * re-initialises it only when the application config actually changes
 * (which keeps long-running workers and tests predictable).
 */
class QueryBuilderManager
{
    protected ?string $initializedSignature = null;

    public function __construct(
        protected ConfigRepository $config,
        protected ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Push the Laravel config into the underlying static builder.
     */
    public function configure(): void
    {
        $builderConfig = $this->builderConfig();
        $signature = md5(serialize($builderConfig));

        if ($signature === $this->initializedSignature) {
            return;
        }

        BaseBuilder::init($builderConfig, $this->logger);
        $this->initializedSignature = $signature;
    }

    public function connection(?string $name = null): Connection
    {
        $this->configure();

        return BaseBuilder::connection($name);
    }

    public function table(string $name): Query
    {
        return $this->connection()->table($name);
    }

    /**
     * Alias for table().
     */
    public function index(string $name): Query
    {
        return $this->connection()->index($name);
    }

    public function sql(string $sql): Query
    {
        return $this->connection()->sql($sql);
    }

    public function getDefaultConnection(): string
    {
        return (string) $this->config->get('manticore.defaultConnection', 'default');
    }

    public function setDefaultConnection(string $name): void
    {
        $this->config->set('manticore.defaultConnection', $name);
        $this->initializedSignature = null;
        BaseBuilder::forgetConnections();
    }

    /**
     * Drop cached PDO connections without changing config.
     */
    public function forgetConnections(): void
    {
        BaseBuilder::forgetConnections();
    }

    public function getLogger(): ?LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Forward static helpers (showTables, create, drop, describe, ...) to the
     * upstream builder and connection methods to the active connection.
     */
    public function __call(string $method, array $parameters): mixed
    {
        $this->configure();

        if (method_exists(BaseBuilder::class, $method)) {
            return BaseBuilder::$method(...$parameters);
        }

        return $this->connection()->{$method}(...$parameters);
    }

    /**
     * Only the keys the static builder understands. App-specific sections
     * (http, logging, catalog_index, vector, …) stay in Laravel config.
     *
     * @return array{defaultConnection: string, connections: array<string, mixed>}
     */
    protected function builderConfig(): array
    {
        $config = (array) $this->config->get('manticore', []);

        $connections = $config['connections'] ?? [];
        if (! is_array($connections)) {
            $connections = [];
        }

        // Backward compatibility with the old flat "mysql-connection" section.
        $legacyMysql = $this->config->get('manticore.mysql-connection');
        if (is_array($legacyMysql) && $legacyMysql !== [] && ! isset($connections['default'])) {
            $connections['default'] = $legacyMysql;
        }

        return [
            'defaultConnection' => (string) ($config['defaultConnection'] ?? 'default'),
            'connections' => $connections,
        ];
    }
}
