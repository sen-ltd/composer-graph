<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph;

/**
 * Immutable result of parsing a composer.lock file.
 */
final class ParsedLockfile
{
    public function __construct(
        /** @var array<string,Package> keyed by package name */
        public readonly array $packages,
        /** @var array<string,string> platform requirements (e.g. php, ext-mbstring) */
        public readonly array $platform,
        /** @var array<string,string> */
        public readonly array $platformDev,
    ) {
    }

    public function get(string $name): ?Package
    {
        return $this->packages[$name] ?? null;
    }

    /** @return list<Package> */
    public function all(): array
    {
        return array_values($this->packages);
    }

    /** @return list<Package> */
    public function runtime(): array
    {
        return array_values(array_filter(
            $this->packages,
            static fn(Package $p) => !$p->isDev,
        ));
    }

    /** @return list<Package> */
    public function dev(): array
    {
        return array_values(array_filter(
            $this->packages,
            static fn(Package $p) => $p->isDev,
        ));
    }
}
