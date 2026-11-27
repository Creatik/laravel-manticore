# Changelog

All notable changes to `drashupkin/laravel-manticore` are documented in this file.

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
