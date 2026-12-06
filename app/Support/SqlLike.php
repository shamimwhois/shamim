<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Cross-database safe LIKE query helper.
 *
 * SQLite treats backslash escapes as literal characters unless an explicit
 * `ESCAPE '\'` clause is attached. PostgreSQL supports `ILIKE` natively.
 */
final class SqlLike
{
    /**
     * Escape LIKE wildcard metacharacters (`\`, `%`, `_`).
     */
    public static function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Apply a case-insensitive LIKE/ILIKE constraint across one or more columns.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     */
    public static function whereContains(Builder $query, array $columns, string $term): void
    {
        $pattern = '%'.self::escape($term).'%';
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : 'sqlite';

        $query->where(function (Builder $nested) use ($columns, $pattern, $driver, $connection): void {
            foreach ($columns as $index => $column) {
                $wrapped = self::wrapSafeColumn($connection, $column);
                $sql = match ($driver) {
                    'pgsql' => "{$wrapped} ILIKE ? ESCAPE '\\'",
                    'sqlite' => "{$wrapped} LIKE ? ESCAPE '\\'",
                    default => "{$wrapped} LIKE ?",
                };

                if ($index === 0) {
                    /** @phpstan-ignore argument.type (Wrapped identifier is validated by wrapSafeColumn; value is bound.) */
                    $nested->whereRaw($sql, [$pattern]);
                } else {
                    /** @phpstan-ignore argument.type (Wrapped identifier is validated by wrapSafeColumn; value is bound.) */
                    $nested->orWhereRaw($sql, [$pattern]);
                }
            }
        });
    }

    /**
     * Apply a prefix LIKE constraint (`prefix%`) safely on SQLite, PostgreSQL, and MySQL.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function orWherePrefix(Builder $query, string $column, string $prefix): void
    {
        $pattern = self::escape($prefix).'%';
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : 'sqlite';
        $wrapped = self::wrapSafeColumn($connection, $column);

        $sql = in_array($driver, ['sqlite', 'pgsql'], true)
            ? "{$wrapped} LIKE ? ESCAPE '\\'"
            : "{$wrapped} LIKE ?";

        /** @phpstan-ignore argument.type (Wrapped identifier is validated by wrapSafeColumn; value is bound.) */
        $query->orWhereRaw($sql, [$pattern]);
    }

    private static function wrapSafeColumn(mixed $connection, string $column): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $column) !== 1) {
            throw new InvalidArgumentException("Invalid SQL column identifier [{$column}].");
        }

        return $connection instanceof Connection
            ? $connection->getQueryGrammar()->wrap($column)
            : '"'.$column.'"';
    }
}
