<?php

declare(strict_types=1);

namespace Annexhack\Manticore;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

class ManticoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/manticore.php', 'manticore');

        $this->app->singleton(ManticoreManager::class, function (Container $app): ManticoreManager {
            return new ManticoreManager($app['config'], $this->resolveLogger($app));
        });
        $this->app->alias(ManticoreManager::class, 'manticore');

        $this->app->singleton(QueryBuilderManager::class, function (Container $app): QueryBuilderManager {
            return new QueryBuilderManager($app['config'], $this->resolveLogger($app));
        });
        $this->app->alias(QueryBuilderManager::class, 'manticore.db');
    }

    public function boot(): void
    {
        // Keeps direct static calls to Annexhack\Manticore\QueryBuilder\Builder
        // working without an explicit Builder::init() in application code.
        $this->app->make(QueryBuilderManager::class)->configure();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/manticore.php' => $this->app->configPath('manticore.php'),
            ], 'manticore-config');
        }
    }

    protected function resolveLogger(Container $app): ?LoggerInterface
    {
        if (! $app['config']->get('manticore.logging', false)) {
            return null;
        }

        return $app->bound('log') ? $app->make('log') : null;
    }
}
