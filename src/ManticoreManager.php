<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Creatik\Manticore\Http\TokenRequest;
use Creatik\Manticore\Sql\Statement;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Manticoresearch\Client;
use Manticoresearch\Search;
use Manticoresearch\Table;
use Psr\Log\LoggerInterface;

/**
 * Laravel-friendly wrapper around the official Manticore Search HTTP client
 * (manticoresoftware/manticoresearch-php).
 *
 * Client is created lazily, so the manager can be resolved in the container
 * without opening a connection.
 */
class ManticoreManager
{
    protected ?Client $client = null;

    public function __construct(
        protected ConfigRepository $config,
        protected ?LoggerInterface $logger = null,
        protected ?string $connectionName = null,
        protected ?int $timeout = null,
    ) {
    }

    /**
     * Underlying official client.
     */
    public function client(): Client
    {
        return $this->client ??= $this->makeClient();
    }

    /**
     * Select a named HTTP connection or override the timeout.
     *
     * Keeps the previous timeout-only signature working:
     *     Manticore::connection(5);
     *     Manticore::connection('analytics', 3);
     */
    public function connection(string|int|null $name = null, ?int $timeout = null): static
    {
        if (is_int($name)) {
            $timeout = $name;
            $name = $this->connectionName;
        }

        return new static($this->config, $this->logger, $name, $timeout);
    }

    public function getDefaultConnection(): string
    {
        return (string) $this->config->get('manticore.http.default', 'default');
    }

    /**
     * Laravel-style query builder over HTTP JSON search.
     */
    public function query(string $table): Query
    {
        $connection = $this->resolveConnection();

        return new Query($this->client(), $table, [
            'prefix' => (string) ($connection['prefix'] ?? $this->config->get('manticore.connections.default.prefix', '')),
            'force_prefix' => (bool) ($connection['force_prefix'] ?? $this->config->get('manticore.connections.default.force_prefix', false)),
        ]);
    }

    /**
     * Raw official Table API (low-level).
     */
    public function table(string $name): Table
    {
        return $this->client()->table($name);
    }

    public function search(string $table): Search
    {
        return $this->table($table)->search('');
    }

    /**
     * Run raw SQL through the HTTP /sql endpoint.
     *
     * With $raw = true SHOW/SELECT statements return an array of rows.
     *
     * @return array<int, mixed>
     */
    public function sql(string $query, bool $raw = true): array
    {
        $result = $this->client()->sql($query, $raw);

        return is_array($result) ? $result : [];
    }

    /**
     * Create or rotate a bearer token for the configured HTTP user. Requires basic auth.
     *
     * @param  array<string, mixed>  $body
     */
    public function token(array $body = []): mixed
    {
        $response = $this->client()->request(new TokenRequest(['body' => $body]));

        return $response->getResponse();
    }

    /**
     * Create a chat model used by conversational search.
     *
     * @param  array<string, string|int>  $options
     * @return array<int, mixed>
     * @see https://manual.manticoresearch.com/Searching/Conversational_search
     */
    public function createChatModel(string $name, array $options): array
    {
        return $this->sql($this->createChatModelSql($name, $options));
    }

    /**
     * SQL for CREATE CHAT MODEL, without sending it.
     *
     * @param  array<string, string|int>  $options
     */
    public function createChatModelSql(string $name, array $options): string
    {
        return Statement::createChatModel($name, $options);
    }

    /**
     * SQL for SHOW CHAT MODELS, without sending it.
     */
    public function showChatModelsSql(): string
    {
        return Statement::showChatModels();
    }

    /**
     * SQL for DESCRIBE CHAT MODEL, without sending it.
     */
    public function describeChatModelSql(string $name): string
    {
        return Statement::describeChatModel($name);
    }

    /**
     * SQL for DROP CHAT MODEL, without sending it.
     */
    public function dropChatModelSql(string $name, bool $ifExists = false): string
    {
        return Statement::dropChatModel($name, $ifExists);
    }

    /**
     * SHOW TABLES, optionally filtered by a LIKE pattern.
     *
     * @return array<int, mixed>
     */
    public function showTables(?string $like = null): array
    {
        return $this->sql($this->showTablesSql($like));
    }

    /**
     * SQL for SHOW TABLES, without sending it.
     */
    public function showTablesSql(?string $like = null): string
    {
        return Statement::showTables($like);
    }

    /**
     * SHOW STATUS counters for this node.
     *
     * @return array<int, mixed>
     */
    public function serverStatus(): array
    {
        return $this->sql(Statement::showStatus());
    }

    /**
     * SHOW VARIABLES, optionally filtered by a LIKE pattern.
     *
     * @return array<int, mixed>
     */
    public function variables(?string $like = null): array
    {
        return $this->sql(Statement::showVariables($like));
    }

    /**
     * SQL for SHOW VARIABLES, without sending it.
     */
    public function variablesSql(?string $like = null): string
    {
        return Statement::showVariables($like);
    }

    /**
     * SHOW THREADS.
     *
     * @return array<int, mixed>
     */
    public function threads(): array
    {
        return $this->sql(Statement::showThreads());
    }

    /**
     * SHOW META for the latest statement in the session.
     *
     * @return array<int, mixed>
     */
    public function meta(): array
    {
        return $this->sql(Statement::showMeta());
    }

    /**
     * SHOW PROFILE for the latest statement in the session.
     *
     * @return array<int, mixed>
     */
    public function profile(): array
    {
        return $this->sql(Statement::showProfile());
    }

    /**
     * SHOW PLAN for the latest statement in the session.
     *
     * @return array<int, mixed>
     */
    public function plan(): array
    {
        return $this->sql(Statement::showPlan());
    }

    /**
     * SHOW WARNINGS for the latest statement in the session.
     *
     * @return array<int, mixed>
     */
    public function warnings(): array
    {
        return $this->sql(Statement::showWarnings());
    }

    /**
     * FLUSH ATTRIBUTES.
     *
     * @return array<int, mixed>
     */
    public function flushAttributes(): array
    {
        return $this->sql(Statement::flushAttributes());
    }

    /**
     * FLUSH HOSTNAMES.
     *
     * @return array<int, mixed>
     */
    public function flushHostnames(): array
    {
        return $this->sql(Statement::flushHostnames());
    }

    /**
     * FLUSH LOGS.
     *
     * @return array<int, mixed>
     */
    public function flushLogs(): array
    {
        return $this->sql(Statement::flushLogs());
    }

    /**
     * Escape a value for use inside a MATCH() query.
     */
    public function escapeMatch(string $value): string
    {
        return Table::escape($value);
    }

    /**
     * @return array<string, mixed>
     */
    public function connectionConfig(): array
    {
        return $this->resolveConnection();
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveConnection(): array
    {
        $http = (array) $this->config->get('manticore.http', []);
        $name = $this->connectionName ?? ($http['default'] ?? 'default');

        if (isset($http['connections'][$name]) && is_array($http['connections'][$name])) {
            return $http['connections'][$name];
        }

        // Backward compatibility with the old flat "connection" section.
        $legacy = $this->config->get('manticore.connection');

        if (is_array($legacy) && $legacy !== []) {
            return $legacy;
        }

        if ($this->connectionName !== null) {
            throw new \InvalidArgumentException(
                sprintf('Manticore HTTP connection [%s] is not configured.', $this->connectionName)
            );
        }

        return [];
    }

    protected function makeClient(): Client
    {
        $connection = $this->resolveConnection();

        $timeout = $this->timeout ?? (int) ($connection['timeout'] ?? 10);
        $timeout = $timeout > 0 ? $timeout : 10;

        $config = [
            'host' => (string) ($connection['host'] ?? '127.0.0.1'),
            'port' => (int) ($connection['port'] ?? 9308),
            'timeout' => $timeout,
            'connect_timeout' => (int) ($connection['connect_timeout'] ?? min($timeout, 10)),
        ];

        foreach (['transport', 'path', 'scheme', 'proxy', 'username', 'password', 'headers', 'curl', 'persistent'] as $key) {
            if (array_key_exists($key, $connection) && $connection[$key] !== null) {
                $config[$key] = $connection[$key];
            }
        }

        // Optional multi-node setup: "nodes" is a list of connection arrays.
        if (! empty($connection['nodes']) && is_array($connection['nodes'])) {
            $config['connections'] = $connection['nodes'];
            unset($config['host'], $config['port']);
        }

        if (isset($connection['retries'])) {
            $config['retries'] = (int) $connection['retries'];
        }

        if (isset($connection['connectionStrategy'])) {
            $config['connectionStrategy'] = $connection['connectionStrategy'];
        }

        return new Client($config, $this->logger);
    }
}
