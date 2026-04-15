<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph;

/**
 * Parses composer.lock into a typed package list.
 *
 * composer.lock format (documented at getcomposer.org):
 *   {
 *     "packages":     [ { "name": "...", "version": "...", "require": {...}, "replace": {...} } ],
 *     "packages-dev": [ ... ],
 *     "platform":     { "php": ">=8.2" },
 *     "platform-dev": { ... }
 *   }
 *
 * Pure: string path → ParsedLockfile. Never touches Composer's SDK.
 */
final class LockfileParser
{
    /**
     * @throws \RuntimeException if the file is missing, unreadable, or not valid JSON.
     */
    public static function parseFile(string $path): ParsedLockfile
    {
        if (!is_file($path)) {
            throw new \RuntimeException("composer.lock not found: {$path}");
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("unable to read: {$path}");
        }
        return self::parseString($raw);
    }

    public static function parseString(string $json): ParsedLockfile
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('invalid composer.lock JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data)) {
            throw new \RuntimeException('composer.lock root must be an object');
        }

        $packages = [];
        foreach (self::extractPackages($data, 'packages') as $pkg) {
            $pkg->isDev = false;
            $packages[$pkg->name] = $pkg;
        }
        foreach (self::extractPackages($data, 'packages-dev') as $pkg) {
            // packages-dev should not override a non-dev package with the same name,
            // but Composer enforces disjointness, so we trust the lockfile.
            if (!isset($packages[$pkg->name])) {
                $pkg->isDev = true;
                $packages[$pkg->name] = $pkg;
            }
        }

        $platform = self::stringMap($data['platform'] ?? []);
        $platformDev = self::stringMap($data['platform-dev'] ?? []);

        return new ParsedLockfile($packages, $platform, $platformDev);
    }

    /**
     * @return list<Package>
     */
    private static function extractPackages(array $data, string $key): array
    {
        $raw = $data[$key] ?? [];
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry) || !isset($entry['name']) || !is_string($entry['name'])) {
                continue;
            }
            $out[] = new Package(
                name: $entry['name'],
                version: is_string($entry['version'] ?? null) ? $entry['version'] : 'dev',
                require: self::stringMap($entry['require'] ?? []),
                requireDev: self::stringMap($entry['require-dev'] ?? []),
                replace: self::stringMap($entry['replace'] ?? []),
                provide: self::stringMap($entry['provide'] ?? []),
                isDev: false,
            );
        }
        return $out;
    }

    /**
     * @return array<string,string>
     */
    private static function stringMap(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
