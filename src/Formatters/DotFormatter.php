<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Formatters;

use SenLtd\ComposerGraph\Graph;

/**
 * GraphViz DOT output. Pipe through `dot -Tsvg` to render.
 *
 *   digraph composer {
 *     rankdir=LR;
 *     "vendor/pkg" [label="vendor/pkg\n1.2.3"];
 *     "vendor/pkg" -> "dep/one";
 *   }
 */
final class DotFormatter
{
    public function __construct(
        private readonly Graph $graph,
        private readonly int $maxDepth = PHP_INT_MAX,
    ) {
    }

    /**
     * @param list<string> $roots
     */
    public function format(array $roots): string
    {
        $visited = [];
        $edges = [];
        foreach ($roots as $root) {
            $this->collect($root, 0, [], $visited, $edges);
        }
        $out = "digraph composer {\n";
        $out .= "  rankdir=LR;\n";
        $out .= "  node [shape=box, style=\"rounded,filled\", fontname=\"Helvetica\", fillcolor=\"#f0f0f0\"];\n";
        ksort($visited);
        foreach ($visited as $name => $_) {
            $version = $this->graph->version($name);
            $color = $this->graph->isDev($name) ? '#fde0e0'
                : ($this->graph->isPlatformName($name) ? '#e0e8fd' : '#f0f0f0');
            $label = $version !== '' ? $name . '\\n' . $version : $name;
            $out .= sprintf(
                "  \"%s\" [label=\"%s\", fillcolor=\"%s\"];\n",
                $this->esc($name),
                $this->esc($label),
                $color,
            );
        }
        sort($edges);
        foreach (array_unique($edges) as $edge) {
            [$from, $to] = explode("\0", $edge, 2);
            $out .= sprintf("  \"%s\" -> \"%s\";\n", $this->esc($from), $this->esc($to));
        }
        $out .= "}\n";
        return $out;
    }

    /**
     * @param list<string> $path
     * @param array<string,true> $visited
     * @param list<string> $edges
     */
    private function collect(string $name, int $depth, array $path, array &$visited, array &$edges): void
    {
        if (isset($visited[$name])) {
            return;
        }
        $visited[$name] = true;
        if (in_array($name, $path, true) || $depth >= $this->maxDepth) {
            return;
        }
        $path[] = $name;
        foreach ($this->graph->edgesFrom($name) as $child) {
            $edges[] = $name . "\0" . $child;
            $this->collect($child, $depth + 1, $path, $visited, $edges);
        }
    }

    private function esc(string $s): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $s);
    }
}
