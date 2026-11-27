# Changelog

All notable changes to `drashupkin/laravel-manticore` are documented in this file.

## Unreleased

- Rename package namespace to `Creatik\Manticore`.
- Lazy PDO: sockets open only on `exec()` / real queries, not on `table()` / `toSql()`.
- `Builder::forgetConnections()` / `QueryBuilderManager::forgetConnections()` for workers and tests.
- Pass only query-builder keys into the static builder (leave `http`, `logging`,
  and app sections untouched).
- Fallback to legacy flat `mysql-connection` when `connections.default` is absent.
- Enforce `declare(strict_types=1)` on remaining QueryBuilder classes.
- Expand package tests: `toSql()` with `?`-prefix, `whereIn`, lazy PDO, legacy fallbacks.
- GitHub Actions PHPUnit matrix (PHP 8.1–8.4 × Laravel 10–13).

## 1.0.0 - 2026-11-27

- Initial release.
- Laravel service provider with auto-discovery.
- HTTP client wrapper for `manticoresoftware/manticoresearch-php` (facade `Manticore`).
- Built-in query builder (facade `ManticoreDb`) ported from
  `avadim/manticore-query-builder-php` into `src/QueryBuilder/`; the external
  Composer dependency is no longer required.
- Automatic query builder initialisation from `config/manticore.php`.
- Named HTTP connections and per-call timeout overrides.
- Publishable configuration.
