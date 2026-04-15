<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph;

/**
 * A single package entry from composer.lock.
 *
 * Note: `require` and `require-dev` here are the dependencies declared by
 * THIS package on OTHER packages (i.e. the edges in the dep graph).
 * They are NOT the top-level project's requirements — those come from
 * composer.json, which we deliberately do not read (the lockfile is the
 * resolved source of truth).
 */
final class Package
{
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        /** @var array<string,string> package-name → constraint */
        public readonly array $require,
        /** @var array<string,string> */
        public readonly array $requireDev,
        /** @var array<string,string> package-name → constraint replaced */
        public readonly array $replace,
        /** @var array<string,string> package-name → constraint provided */
        public readonly array $provide,
        public bool $isDev,
    ) {
    }
}
