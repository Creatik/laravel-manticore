<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Psr\Log\LoggerInterface;

/**
 * Laravel facade entry for ManticoreDb.
 *
 * Builds the same HTTP Query layer as Manticore::query() so CRM-style
 * ManticoreDb::table('?catalog')->match(...)->get() uses the official client.
 */
class QueryBuilderManager
{
    public function __construct(
        protected ConfigRepository $config,
        protected ?LoggerInterface $logger = null,
        protected ?ManticoreManager $manticore = null,
    ) {
    }

    /**
     * Kept for BC with the service provider boot() call.
     */
    public function configure(): void
    {
        // HTTP Query does not need static init.
    }

    public function manticore(): ManticoreManager
    {
        return $this->manticore ??= app(ManticoreManager::class);
    }

    public function connection(?string $name = null): ManticoreManager
    {
        if ($name === null) {
            return $this->manticore();
        }

        return $this->manticore()->connection($name);
    }

    public function table(string $name): Query
    {
        return $this->manticore()->query($name);
    }

    /**
     * Alias for table().
     */
    public function index(string $name): Query
    {
        return $this->table($name);
    }

    public function query(string $table): Query
    {
        return $this->table($table);
    }

    /**
     * Raw SQL via HTTP /sql endpoint.
     *
     * @return array<int, mixed>
     */
    public function sql(string $sql, bool $raw = true): array
    {
        return $this->manticore()->sql($sql, $raw);
    }

    public function getDefaultConnection(): string
    {
        return $this->manticore()->getDefaultConnection();
    }

    public function setDefaultConnection(string $name): void
    {
        $this->config->set('manticore.http.default', $name);
        $this->config->set('manticore.defaultConnection', $name);
    }

    public function forgetConnections(): void
    {
        // No PDO cache on the HTTP path.
    }

    public function getLogger(): ?LoggerInterface
    {
        return $this->logger;
    }

    /**
     * @param  array<int, mixed>  $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->manticore()->{$method}(...$parameters);
    }
}
