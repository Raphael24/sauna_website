<?php

declare(strict_types=1);

/**
 * Zugriff auf config.php mit Punkt-Notation, z. B. Config::get('session.threshold').
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException('config.php fehlt. Bitte config.sample.php kopieren, in config.php umbenennen und ausfüllen.');
        }
        $values = require $file;
        if (!is_array($values)) {
            throw new RuntimeException('config.php muss ein Array zurückgeben.');
        }
        self::$values = $values;
    }

    public static function get(string $path, mixed $default = null): mixed
    {
        $node = self::$values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return $default;
            }
            $node = $node[$key];
        }
        return $node;
    }

    public static function float(string $path, float $default): float
    {
        return (float) self::get($path, $default);
    }

    public static function int(string $path, int $default): int
    {
        return (int) self::get($path, $default);
    }

    public static function bool(string $path, bool $default = false): bool
    {
        return (bool) self::get($path, $default);
    }

    public static function debug(): bool
    {
        return self::bool('debug');
    }

    /**
     * Einstellungen für die Session-Erkennung, mit Standardwerten.
     *
     * @return array{threshold: float, min_minutes: int, merge_minutes: int, max_gap_minutes: int}
     */
    public static function sessionSettings(): array
    {
        return [
            'threshold'       => self::float('session.threshold', 40.0),
            'min_minutes'     => max(0, self::int('session.min_minutes', 5)),
            'merge_minutes'   => max(0, self::int('session.merge_minutes', 10)),
            'max_gap_minutes' => max(1, self::int('session.max_gap_minutes', 30)),
        ];
    }
}
