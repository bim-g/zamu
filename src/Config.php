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

    private static function isAbsolute(string $path): bool
    {
        return $path[0] === '/' || $path[0] === '\\' || preg_match('#^[A-Za-z]:[/\\\\]#', $path) === 1;
    }
}
