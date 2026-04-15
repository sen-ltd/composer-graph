<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph;

/**
 * Builds a directed dependency graph from a ParsedLockfile.
 *
 * Edges:
 *   A → B  iff  A's `require` (or `require-dev` when includeDev = true) lists B
 *   AND B exists in the lockfile's package set (or is a platform requirement,
 *   when includePlatform = true).
 *
 * The graph handles Composer's `replace` mechanism: if package X replaces
 * package Y, then a require on Y resolves to X. Platform packages (php,
 * ext-*, lib-*) are treated as leaf nodes with no outgoing edges.
 *
 * Pure: lockfile → graph. No I/O.
 */
final class Graph
{
    /** @var array<string,Package> */
    private array $byName;

    /** @var array<string,string> key = requested-name, value = actual-package-name (after replaces) */
    private array $replacesIndex;

    /** @var array<string,string> platform → constraint */
    private array $platform;

    public function __construct(
        private readonly ParsedLockfile $lockfile,
        private readonly bool $includeDev = false,
        private readonly bool $includePlatform = false,
    ) {
        $this->byName = $this->lockfile->packages;
        $this->platform = $includeDev
            ? array_merge($this->lockfile->platform, $this->lockfile->platformDev)
            : $this->lockfile->platform;
        $this->replacesIndex = $this->buildReplacesIndex();
    }

    /**
     * Build a map from "requested name" to "actual package name".
     * If package X declares `"replace": { "psr/log-implementation": "^1.0" }`,
     * then a require on "psr/log-implementation" resolves to X.
     *
     * @return array<string,string>
     */
    private function buildReplacesIndex(): array
    {
        $idx = [];
        foreach ($this->byName as $actualName => $pkg) {
            foreach ($pkg->replace as $replacedName => $_constraint) {
                // Do NOT let a replaces-entry overwrite a concrete package.
                // If psr/log exists as its own entry, we prefer that.
                if (!isset($this->byName[$replacedName]) && !isset($idx[$replacedName])) {
                    $idx[$replacedName] = $actualName;
                }
            }
        }
        return $idx;
    }

    /**
     * Resolve a requested dependency name to the actual package node.
     *
     * Returns null if the dependency is not present in the graph
     * (e.g. a platform requirement when includePlatform = false).
     */
    public function resolve(string $name): ?string
    {
        if (isset($this->byName[$name])) {
            return $name;
        }
        if (isset($this->replacesIndex[$name])) {
            return $this->replacesIndex[$name];
        }
        if ($this->includePlatform && $this->isPlatformName($name)) {
            return $name;
        }
        return null;
    }

    /**
     * Is this a platform requirement (php, ext-*, lib-*, hhvm)?
     */
    public function isPlatformName(string $name): bool
    {
        return $name === 'php'
            || $name === 'hhvm'
            || str_starts_with($name, 'php-')
            || str_starts_with($name, 'ext-')
            || str_starts_with($name, 'lib-');
    }

    /**
     * @return list<string> outgoing edges from $name (actual package names or platform names)
     */
    public function edgesFrom(string $name): array
    {
        $pkg = $this->byName[$name] ?? null;
        if ($pkg === null) {
            // Platform leaf, or unknown.
            return [];
        }
        $deps = $pkg->require;
        if ($this->includeDev) {
            $deps = array_merge($deps, $pkg->requireDev);
        }
        $out = [];
        foreach (array_keys($deps) as $depName) {
            $resolved = $this->resolve($depName);
            if ($resolved !== null && $resolved !== $name) {
                $out[] = $resolved;
            }
        }
        // Deduplicate while preserving first-occurrence order.
        return array_values(array_unique($out));
    }

    /**
     * The "root" of the graph is the set of packages nothing else requires.
     * (composer.lock doesn't record the top-level composer.json directly, so
     * we infer roots as the packages with no inbound edges.)
     *
     * @return list<string>
     */
    public function roots(): array
    {
        $hasInbound = [];
        foreach (array_keys($this->byName) as $name) {
            foreach ($this->edgesFrom($name) as $child) {
                $hasInbound[$child] = true;
            }
        }
        $roots = [];
        foreach ($this->byName as $name => $pkg) {
            if (!$this->includeDev && $pkg->isDev) {
                continue;
            }
            if (!isset($hasInbound[$name])) {
                $roots[] = $name;
            }
        }
        sort($roots);
        return $roots;
    }

    /**
     * Depth-first walk rooted at $start, with cycle detection.
     * Callback receives (name, depth, path) for each visited node.
     * Returns the set of visited names.
     *
     * @param callable(string,int,list<string>):void $visit
     * @return array<string,true>
     */
    public function walk(string $start, callable $visit, int $maxDepth = PHP_INT_MAX): array
    {
        $visited = [];
        $this->dfs($start, 0, [], $visited, $visit, $maxDepth);
        return $visited;
    }

    /** @param list<string> $path @param array<string,true> $visited @param callable(string,int,list<string>):void $visit */
    private function dfs(string $name, int $depth, array $path, array &$visited, callable $visit, int $maxDepth): void
    {
        if (in_array($name, $path, true)) {
            // Cycle: emit the cycle node once more (marked via path) then stop.
            $visit($name, $depth, $path);
            return;
        }
        $visit($name, $depth, $path);
        $visited[$name] = true;
        if ($depth >= $maxDepth) {
            return;
        }
        $path[] = $name;
        foreach ($this->edgesFrom($name) as $child) {
            $this->dfs($child, $depth + 1, $path, $visited, $visit, $maxDepth);
        }
    }

    /**
     * Inverse lookup: which packages depend (directly) on $target?
     *
     * @return list<string>
     */
    public function dependents(string $target): array
    {
        $out = [];
        foreach ($this->byName as $name => $pkg) {
            foreach ($this->edgesFrom($name) as $child) {
                if ($child === $target) {
                    $out[] = $name;
                    break;
                }
            }
        }
        sort($out);
        return $out;
    }

    public function version(string $name): string
    {
        return $this->byName[$name]->version ?? ($this->platform[$name] ?? '');
    }

    /** @return array<string,Package> */
    public function packages(): array
    {
        return $this->byName;
    }

    public function isDev(string $name): bool
    {
        return isset($this->byName[$name]) && $this->byName[$name]->isDev;
    }

    /** @return array<string,string> */
    public function platformMap(): array
    {
        return $this->platform;
    }

    /**
     * Compute summary stats for --stats flag.
     *
     * @return array{total:int,runtime:int,dev:int,direct:int,transitive:int,maxDepth:int,cycles:int}
     */
    public function stats(): array
    {
        $total = count($this->byName);
        $runtime = count($this->lockfile->runtime());
        $dev = count($this->lockfile->dev());

        $roots = $this->roots();
        $direct = 0;
        foreach ($roots as $r) {
            $direct += count($this->edgesFrom($r));
        }

        $maxDepth = 0;
        $cycles = 0;
        foreach ($roots as $r) {
            $this->walk($r, function (string $_n, int $d, array $path) use (&$maxDepth, &$cycles): void {
                if ($d > $maxDepth) {
                    $maxDepth = $d;
                }
                if (in_array($_n, $path, true)) {
                    $cycles++;
                }
            });
        }

        $transitive = max(0, $total - $direct);
        return [
            'total' => $total,
            'runtime' => $runtime,
            'dev' => $dev,
            'direct' => $direct,
            'transitive' => $transitive,
            'maxDepth' => $maxDepth,
            'cycles' => $cycles,
        ];
    }
}
