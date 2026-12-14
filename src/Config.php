<?php

namespace Wepesi\Zamu;

/**
 * Zamu's settings and the location of its trace database, resolved the same
 * way for the HTTP API (vendor/bin/zamu) and for the PHP SDK (Zamu::init()),
 * so both always read and write the same file.
 *
 * The database path is, in order of precedence:
 *   1. the path given by the caller (Zamu::init(['dataPath' => ...]))
 *   2. the ZAMU_DATABASE environment variable
 *   3. database.path in config/config.json
 *   4. data/traces.sqlite
 * A relative path is relative to the Zamu package root, never to the
 * current working directory.
 */
final class Config
{
    public const DEFAULT_DATABASE = 'data/traces.sqlite';

    /** The Zamu package root: the directory that holds src/ and config/. */
    public static function packageRoot(): string
    {
        return dirname(__DIR__);
    }

    public static function defaultConfigPath(): string
    {
        return self::packageRoot() . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.json';
    }

    /**
     * Read a config file. A missing or invalid file gives an empty config, so
     * every setting falls back to its default.
     *
     * @return array<string, mixed>
     */
    public static function load(?string $path = null): array
    {
        $path = $path ?? self::defaultConfigPath();
        if (!is_file($path)) {
            return [];
        }
        $config = json_decode((string)file_get_contents($path), true);
        return is_array($config) ? $config : [];
    }

    /**
     * The absolute path of the trace database. Its directory is created if
     * it does not exist yet.
     *
     * @param array<string, mixed> $config
     */
    public static function databasePath(array $config, ?string $override = null): string
    {
        $path = $override;
        if ($path === null || $path === '') {
            $path = getenv('ZAMU_DATABASE') ?: null;
        }
        if ($path === null || $path === '') {
            $configured = $config['database']['path'] ?? null;
            $path = is_string($configured) && $configured !== '' ? $configured : self::DEFAULT_DATABASE;
        }

        if (!self::isAbsolute($path)) {
            $relative = preg_replace('#^(\./)+#', '', $path);
            $path = self::packageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        }

        $directory = dirname($path);
        if (!is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        return $path;
    }

    /**
     * How many days of traces the cleanup keeps: database.retention_days,
     * 30 when it is missing or not a positive number.
     *
     * @param array<string, mixed> $config
     */
    public static function retentionDays(array $config): int
    {
        $days = $config['database']['retention_days'] ?? null;
        return is_numeric($days) && (int)$days > 0 ? (int)$days : 30;
    }

    /**
     * The name of the project this Zamu belongs to, shown in the dashboard
     * and the start message so two projects' Zamu can be told apart:
     *   1. the ZAMU_PROJECT environment variable
     *   2. project in config/config.json
     *   3. the folder that holds vendor/, when Zamu is installed in an app
     *      (<project>/vendor/wepesi/zamu)
     *   4. the Zamu package's own folder name
     *
     * @param array<string, mixed> $config
     */
    public static function projectName(array $config, ?string $packageRoot = null): string
    {
        $name = getenv('ZAMU_PROJECT') ?: null;
        if ($name === null || trim($name) === '') {
            $configured = $config['project'] ?? null;
            $name = is_string($configured) ? $configured : null;
        }
        if ($name !== null && trim($name) !== '') {
            return trim($name);
        }

        $parts = explode('/', self::projectRoot($packageRoot));
        return end($parts);
    }

    /**
     * The project folder: the one that holds vendor/ when Zamu is installed
     * in an app (<project>/vendor/wepesi/zamu), else the Zamu package itself.
     */
    public static function projectRoot(?string $packageRoot = null): string
    {
        $root = rtrim(str_replace('\\', '/', $packageRoot ?? self::packageRoot()), '/');
        $parts = explode('/', $root);
        $count = count($parts);
        if ($count >= 4 && $parts[$count - 3] === 'vendor') {
            return implode('/', array_slice($parts, 0, $count - 3));
        }
        return $root;
    }

    /**
     * A path to show people: relative to the project folder, with forward
     * slashes, when the file is inside it (vendor/wepesi/zamu/data/traces.sqlite);
     * the full path when it is elsewhere, as a relative one would be wrong.
     */
    public static function displayPath(string $path, ?string $packageRoot = null): string
    {
        $file = str_replace('\\', '/', $path);
        $root = self::projectRoot($packageRoot) . '/';
        $inside = DIRECTORY_SEPARATOR === '\\' || preg_match('#^[A-Za-z]:/#', $root) === 1
            ? stripos($file, $root) === 0
            : strpos($file, $root) === 0;
        return $inside ? substr($file, strlen($root)) : $path;
    }

    private static function isAbsolute(string $path): bool
    {
        return $path[0] === '/' || $path[0] === '\\' || preg_match('#^[A-Za-z]:[/\\\\]#', $path) === 1;
    }
}
