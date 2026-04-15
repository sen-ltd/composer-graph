<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph;

use SenLtd\ComposerGraph\Formatters\DotFormatter;
use SenLtd\ComposerGraph\Formatters\MermaidFormatter;
use SenLtd\ComposerGraph\Formatters\TreeFormatter;

/**
 * CLI entrypoint. Pure-ish: takes argv + a stream callback, returns exit code.
 *
 * Exit codes:
 *   0  success
 *   1  composer.lock missing or unreadable
 *   2  bad args / package not found
 */
final class Cli
{
    public const EXIT_OK = 0;
    public const EXIT_IO = 1;
    public const EXIT_BAD = 2;

    public const VERSION = '0.1.0';

    /**
     * @param list<string> $argv  argv WITHOUT the program name
     * @param callable(string):void $stdout
     * @param callable(string):void $stderr
     */
    public function run(array $argv, callable $stdout, callable $stderr): int
    {
        $opts = $this->parseArgs($argv);
        if (is_int($opts)) {
            return $opts;
        }

        if ($opts['help']) {
            $stdout($this->helpText());
            return self::EXIT_OK;
        }
        if ($opts['version']) {
            $stdout('composer-graph ' . self::VERSION . "\n");
            return self::EXIT_OK;
        }

        $path = $opts['path'];
        $lockPath = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'composer.lock';
        if (!is_file($lockPath)) {
            $stderr("composer.lock not found at: {$lockPath}\n");
            return self::EXIT_IO;
        }

        try {
            $lockfile = LockfileParser::parseFile($lockPath);
        } catch (\RuntimeException $e) {
            $stderr($e->getMessage() . "\n");
            return self::EXIT_IO;
        }

        $graph = new Graph(
            lockfile: $lockfile,
            includeDev: $opts['dev'],
            includePlatform: $opts['platform'],
        );

        // --reverse is a standalone operation.
        if ($opts['reverse'] !== null) {
            $target = $opts['reverse'];
            if ($graph->resolve($target) === null && !isset($lockfile->packages[$target])) {
                $stderr("package not found: {$target}\n");
                return self::EXIT_BAD;
            }
            $deps = $graph->dependents($target);
            if ($deps === []) {
                $stdout("(no packages depend on {$target})\n");
            } else {
                $stdout("packages that depend on {$target}:\n");
                foreach ($deps as $d) {
                    $stdout("  " . $d . "\n");
                }
            }
            return self::EXIT_OK;
        }

        // Determine the roots to render.
        if ($opts['only'] !== null) {
            $resolved = $graph->resolve($opts['only']);
            if ($resolved === null) {
                $stderr("package not found: {$opts['only']}\n");
                return self::EXIT_BAD;
            }
            $roots = [$resolved];
        } else {
            $roots = $graph->roots();
        }

        $depth = $opts['depth'] ?? PHP_INT_MAX;
        $output = match ($opts['format']) {
            'tree' => (new TreeFormatter($graph, $depth))->format($roots),
            'dot' => (new DotFormatter($graph, $depth))->format($roots),
            'mermaid' => (new MermaidFormatter($graph, $depth))->format($roots),
        };
        $stdout($output);

        if ($opts['stats']) {
            $s = $graph->stats();
            $stdout("\nstats:\n");
            $stdout("  total packages:  {$s['total']}\n");
            $stdout("  runtime:         {$s['runtime']}\n");
            $stdout("  require-dev:     {$s['dev']}\n");
            $stdout("  direct deps:     {$s['direct']}\n");
            $stdout("  transitive:      {$s['transitive']}\n");
            $stdout("  max depth:       {$s['maxDepth']}\n");
            $stdout("  cycles detected: {$s['cycles']}\n");
        }

        return self::EXIT_OK;
    }

    /**
     * @param list<string> $argv
     * @return array{path:string,format:string,depth:?int,dev:bool,only:?string,reverse:?string,stats:bool,platform:bool,help:bool,version:bool}|int
     */
    public function parseArgs(array $argv)
    {
        $path = '.';
        $format = 'tree';
        $depth = null;
        $dev = false;
        $only = null;
        $reverse = null;
        $stats = false;
        $platform = false;
        $help = false;
        $version = false;
        $positional = [];

        for ($i = 0, $n = count($argv); $i < $n; $i++) {
            $a = $argv[$i];
            switch ($a) {
                case '-h':
                case '--help':
                    $help = true;
                    break;
                case '-V':
                case '--version':
                    $version = true;
                    break;
                case '--dev':
                    $dev = true;
                    break;
                case '--no-dev':
                    $dev = false;
                    break;
                case '--platform':
                    $platform = true;
                    break;
                case '--stats':
                    $stats = true;
                    break;
                case '--format':
                    $i++;
                    $format = $argv[$i] ?? '';
                    break;
                case '--depth':
                    $i++;
                    $raw = $argv[$i] ?? '';
                    if (!ctype_digit($raw) || $raw === '') {
                        return self::EXIT_BAD;
                    }
                    $depth = (int) $raw;
                    break;
                case '--only':
                    $i++;
                    $only = $argv[$i] ?? '';
                    if ($only === '') {
                        return self::EXIT_BAD;
                    }
                    break;
                case '--reverse':
                    $i++;
                    $reverse = $argv[$i] ?? '';
                    if ($reverse === '') {
                        return self::EXIT_BAD;
                    }
                    break;
                default:
                    if (str_starts_with($a, '--')) {
                        return self::EXIT_BAD;
                    }
                    $positional[] = $a;
            }
        }

        if (count($positional) > 1) {
            return self::EXIT_BAD;
        }
        if ($positional !== []) {
            $path = $positional[0];
        }
        if (!in_array($format, ['tree', 'dot', 'mermaid'], true)) {
            return self::EXIT_BAD;
        }

        return [
            'path' => $path,
            'format' => $format,
            'depth' => $depth,
            'dev' => $dev,
            'only' => $only,
            'reverse' => $reverse,
            'stats' => $stats,
            'platform' => $platform,
            'help' => $help,
            'version' => $version,
        ];
    }

    private function helpText(): string
    {
        return <<<HELP
composer-graph — visualize composer.lock as a dependency graph

Usage:
  composer-graph [path] [options]

Arguments:
  path                  Project root containing composer.lock (default: .)

Options:
  --format FORMAT       Output format: tree (default), dot, mermaid
  --depth N             Limit tree/graph depth
  --dev                 Include require-dev dependencies
  --no-dev              Exclude require-dev (default)
  --only PACKAGE        Show only the subtree rooted at PACKAGE
  --reverse PACKAGE     Reverse lookup: list packages that depend on PACKAGE
  --platform            Include platform reqs (php, ext-*, lib-*) as nodes
  --stats               Print counts (total, dev, direct, transitive, depth)
  -h, --help            Print this help
  -V, --version         Print version

Exit codes:
  0  success
  1  composer.lock missing or unreadable
  2  bad args / package not found

Examples:
  composer-graph . --format mermaid
  composer-graph . --dev --stats
  composer-graph . --only symfony/console --format dot | dot -Tsvg > deps.svg
  composer-graph . --reverse psr/log

HELP;
    }
}
