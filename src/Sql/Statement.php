<?php

declare(strict_types=1);

namespace Creatik\Manticore\Sql;

use Creatik\Manticore\Functions\Expression;

/**
 * SQL text for the commands listed in the Manticore references.
 *
 * Builders do not open a connection. Callers send the string through /sql.
 *
 * @see https://manual.manticoresearch.com/References
 */
final class Statement
{
    /**
     * Quote a table or column name with backticks.
     */
    public static function quote(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /**
     * CREATE TABLE, optionally IF NOT EXISTS.
     *
     * A column is a type string, or `['type' => 'text', 'options' => ['indexed', 'stored']]`.
     *
     * @param  array<string, string|array{type: string, options?: array<int, string>}>  $columns
     * @param  array<string, string|int|float|bool>  $settings
     */
    public static function createTable(string $table, array $columns, array $settings = [], bool $ifNotExists = false): string
    {
        $fields = [];
        foreach ($columns as $name => $definition) {
            $type = is_array($definition) ? $definition['type'] : $definition;
            $column = self::quote((string) $name).' '.$type;
            foreach (is_array($definition) ? ($definition['options'] ?? []) : [] as $option) {
                $column .= ' '.$option;
            }
            $fields[] = $column;
        }

        $sql = 'CREATE TABLE '.($ifNotExists ? 'IF NOT EXISTS ' : '').self::quote($table);
        if ($fields !== []) {
            $sql .= ' ('.implode(', ', $fields).')';
        }

        return $sql.self::settings($settings);
    }

    /**
     * CREATE TABLE ... LIKE [WITH DATA].
     */
    public static function createTableLike(string $table, string $source, bool $withData = false): string
    {
        $sql = 'CREATE TABLE '.self::quote($table).' LIKE '.self::quote($source);

        return $withData ? $sql.' WITH DATA' : $sql;
    }

    /**
     * DESCRIBE table.
     */
    public static function describe(string $table): string
    {
        return 'DESCRIBE '.self::quote($table);
    }

    /**
     * ALTER TABLE ... ADD COLUMN.
     */
    public static function addColumn(string $table, string $column, string $type): string
    {
        return 'ALTER TABLE '.self::quote($table).' ADD COLUMN '.self::quote($column).' '.$type;
    }

    /**
     * ALTER TABLE ... DROP COLUMN.
     */
    public static function dropColumn(string $table, string $column): string
    {
        return 'ALTER TABLE '.self::quote($table).' DROP COLUMN '.self::quote($column);
    }

    /**
     * ALTER TABLE ... RENAME.
     */
    public static function rename(string $table, string $newName): string
    {
        return 'ALTER TABLE '.self::quote($table).' RENAME '.self::quote($newName);
    }

    /**
     * Rebuild the HNSW graph for every vector column.
     */
    public static function rebuildKnn(string $table): string
    {
        return 'ALTER TABLE '.self::quote($table).' REBUILD KNN';
    }

    /**
     * Regenerate embeddings for one auto-embedding column.
     */
    public static function rebuildEmbeddings(string $table, string $column): string
    {
        return 'ALTER TABLE '.self::quote($table).' REBUILD EMBEDDINGS '.self::quote($column);
    }

    /**
     * Change embedding API settings on an existing vector column.
     *
     * Keys are the SQL names: API_KEY, API_URL, API_TIMEOUT, MAX_INPUT_TOKENS.
     *
     * @param  array<string, string|int>  $settings
     */
    public static function modifyColumn(string $table, string $column, array $settings): string
    {
        $sql = 'ALTER TABLE '.self::quote($table).' MODIFY COLUMN '.self::quote($column);
        foreach ($settings as $name => $value) {
            $literal = is_int($value) ? (string) $value : Expression::quote((string) $value);
            $sql .= ' '.$name.'='.$literal;
        }

        return $sql;
    }

    /**
     * CREATE CHAT MODEL. The name must be letters, digits, and underscores.
     *
     * @param  array<string, string|int>  $options
     */
    public static function createChatModel(string $name, array $options): string
    {
        self::identifier($name);
        $parts = [];
        foreach ($options as $key => $value) {
            $literal = is_int($value) ? (string) $value : Expression::quote((string) $value);
            $parts[] = $key.'='.$literal;
        }

        return 'CREATE CHAT MODEL '.$name.' ('.implode(', ', $parts).')';
    }

    /**
     * SHOW CHAT MODELS.
     */
    public static function showChatModels(): string
    {
        return 'SHOW CHAT MODELS';
    }

    /**
     * DESCRIBE CHAT MODEL.
     */
    public static function describeChatModel(string $name): string
    {
        self::identifier($name);

        return 'DESCRIBE CHAT MODEL '.$name;
    }

    /**
     * DROP CHAT MODEL, optionally IF EXISTS.
     */
    public static function dropChatModel(string $name, bool $ifExists = false): string
    {
        self::identifier($name);

        return 'DROP CHAT MODEL '.($ifExists ? 'IF EXISTS ' : '').$name;
    }

    /**
     * CALL CHAT. Empty conversation id starts a new conversation.
     */
    public static function chat(
        string $query,
        string $table,
        string $model,
        string $conversation = '',
        ?string $vectorField = null,
    ): string {
        $args = [
            Expression::quote($query),
            Expression::quote($table),
            Expression::quote($model),
        ];
        if ($conversation !== '' || $vectorField !== null) {
            $args[] = Expression::quote($conversation);
        }
        if ($vectorField !== null) {
            self::identifier($vectorField);
            $args[] = Expression::quote($vectorField);
        }

        return 'CALL CHAT('.implode(', ', $args).')';
    }

    /**
     * Reject a chat-model or field name that is not a bare identifier.
     */
    private static function identifier(string $name): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new \InvalidArgumentException('Expected a Manticore identifier.');
        }
    }

    /**
     * DROP TABLE, optionally IF EXISTS.
     */
    public static function dropTable(string $table, bool $ifExists = false): string
    {
        return 'DROP TABLE '.($ifExists ? 'IF EXISTS ' : '').self::quote($table);
    }

    /**
     * TRUNCATE TABLE. WITH RECONFIGURE reloads table settings.
     */
    public static function truncate(string $table, bool $withReconfigure = false): string
    {
        $sql = 'TRUNCATE TABLE '.self::quote($table);

        return $withReconfigure ? $sql.' WITH RECONFIGURE' : $sql;
    }

    /**
     * FLUSH RAMCHUNK. Forces a new disk chunk.
     */
    public static function flushRamchunk(string $table): string
    {
        return 'FLUSH RAMCHUNK '.self::quote($table);
    }

    /**
     * FLUSH TABLE. Writes the RAM chunk to disk.
     */
    public static function flushTable(string $table): string
    {
        return 'FLUSH TABLE '.self::quote($table);
    }

    /**
     * SHOW CREATE TABLE.
     */
    public static function showCreateTable(string $table): string
    {
        return 'SHOW CREATE TABLE '.self::quote($table);
    }

    /**
     * SHOW TABLE STATUS.
     */
    public static function tableStatus(string $table): string
    {
        return 'SHOW TABLE '.self::quote($table).' STATUS';
    }

    /**
     * SHOW TABLE SETTINGS.
     */
    public static function tableSettings(string $table): string
    {
        return 'SHOW TABLE '.self::quote($table).' SETTINGS';
    }

    /**
     * SHOW TABLES, optionally filtered by a LIKE pattern.
     */
    public static function showTables(?string $like = null): string
    {
        return $like === null ? 'SHOW TABLES' : 'SHOW TABLES LIKE '.Expression::quote($like);
    }

    /**
     * SHOW STATUS.
     */
    public static function showStatus(): string
    {
        return 'SHOW STATUS';
    }

    /**
     * SHOW VARIABLES, optionally filtered by a LIKE pattern.
     */
    public static function showVariables(?string $like = null): string
    {
        return $like === null ? 'SHOW VARIABLES' : 'SHOW VARIABLES LIKE '.Expression::quote($like);
    }

    /**
     * SHOW THREADS.
     */
    public static function showThreads(): string
    {
        return 'SHOW THREADS';
    }

    /**
     * SHOW META for the latest query in the session.
     */
    public static function showMeta(): string
    {
        return 'SHOW META';
    }

    /**
     * SHOW PROFILE for the latest query in the session.
     */
    public static function showProfile(): string
    {
        return 'SHOW PROFILE';
    }

    /**
     * SHOW PLAN for the latest query in the session.
     */
    public static function showPlan(): string
    {
        return 'SHOW PLAN';
    }

    /**
     * SHOW WARNINGS for the latest query in the session.
     */
    public static function showWarnings(): string
    {
        return 'SHOW WARNINGS';
    }

    /**
     * EXPLAIN QUERY without running the search.
     */
    public static function explain(string $table, string $query): string
    {
        return 'EXPLAIN QUERY '.self::quote($table).' '.Expression::quote($query);
    }

    /**
     * CALL SUGGEST. Options become `value AS name`.
     *
     * @param  array<string, int|string>  $options
     */
    public static function suggest(string $table, string $word, array $options = []): string
    {
        return self::call('SUGGEST', $word, $table, $options);
    }

    /**
     * CALL QSUGGEST.
     *
     * @param  array<string, int|string>  $options
     */
    public static function qsuggest(string $table, string $word, array $options = []): string
    {
        return self::call('QSUGGEST', $word, $table, $options);
    }

    /**
     * CALL KEYWORDS. Pass stats=1 to include hit statistics.
     *
     * @param  array<string, int|string>  $options
     */
    public static function keywords(string $table, string $text, array $options = []): string
    {
        return self::call('KEYWORDS', $text, $table, $options);
    }

    /**
     * CALL SNIPPETS for documents that are not search hits.
     *
     * @param  array<string, int|string>  $options
     */
    public static function snippets(string $table, string $data, string $query, array $options = []): string
    {
        $args = [Expression::quote($data), Expression::quote($table), Expression::quote($query)];
        foreach ($options as $name => $value) {
            $args[] = $value.' AS '.$name;
        }

        return 'CALL SNIPPETS('.implode(', ', $args).')';
    }

    /**
     * FLUSH ATTRIBUTES.
     */
    public static function flushAttributes(): string
    {
        return 'FLUSH ATTRIBUTES';
    }

    /**
     * FLUSH HOSTNAMES.
     */
    public static function flushHostnames(): string
    {
        return 'FLUSH HOSTNAMES';
    }

    /**
     * FLUSH LOGS.
     */
    public static function flushLogs(): string
    {
        return 'FLUSH LOGS';
    }

    /**
     * BEGIN a transaction.
     */
    public static function begin(): string
    {
        return 'BEGIN';
    }

    /**
     * COMMIT the current transaction.
     */
    public static function commit(): string
    {
        return 'COMMIT';
    }

    /**
     * ROLLBACK the current transaction.
     */
    public static function rollback(): string
    {
        return 'ROLLBACK';
    }

    /**
     * @param  array<string, string|int|float|bool>  $settings
     */
    private static function settings(array $settings): string
    {
        $sql = '';
        foreach ($settings as $name => $value) {
            if (is_bool($value)) {
                $value = (int) $value;
            }
            $literal = is_int($value) || is_float($value) ? (string) $value : Expression::quote((string) $value);
            $sql .= ' '.$name.'='.$literal;
        }

        return $sql;
    }

    /**
     * @param  array<string, int|string>  $options
     */
    private static function call(string $name, string $text, string $table, array $options): string
    {
        $args = [Expression::quote($text), Expression::quote($table)];
        foreach ($options as $option => $value) {
            $args[] = $value.' AS '.$option;
        }

        return 'CALL '.$name.'('.implode(', ', $args).')';
    }
}
