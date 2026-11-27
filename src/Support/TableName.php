<?php

declare(strict_types=1);

namespace Creatik\Manticore\Support;

/**
 * Resolves optional "?table" placeholders against a connection prefix.
 */
final class TableName
{
    /**
     * Replace a leading "?" with the connection prefix. With force prefix, prepend it to every name.
     */
    public static function resolve(string $name, string $prefix = '', bool $forcePrefix = false): string
    {
        $name = trim($name);

        if (str_contains($name, '?')) {
            if ($name[0] === '?') {
                return $prefix.substr($name, 1);
            }

            if ($name[0] === $name[-1] && str_starts_with($name, '`?')) {
                return $name[0].$prefix.substr($name, 2, -1).$name[0];
            }
        } elseif ($prefix !== '' && $forcePrefix) {
            if ($name[0] === '`' && $name[0] === $name[-1]) {
                return $name[0].$prefix.substr($name, 1, -1).$name[0];
            }

            return $prefix.$name;
        }

        return $name;
    }
}
