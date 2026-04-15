<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Formatters;

use SenLtd\ComposerGraph\Graph;

/**
 * Mermaid `graph LR` output. Renders natively in GitHub Markdown, so it
 * slots straight into PR descriptions and architecture docs.
 *
 *   graph LR
 *     n0["vendor/pkg<br/>1.2.3"]
 *     n1["dep/one<br/>2.0.0"]
 *     n0 --> n1
 *     classDef dev fill:#fde0e0,stroke:#c00;
 *     class n2 dev;
 */
final class MermaidFormatter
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

        // Stable node id assignment.
        ksort($visited);
        $ids = [];
        $i = 0;
        foreach (array_keys($visited) as $name) {
            $ids[$name] = 'n' . $i++;
        }

        $out = "graph LR\n";
        foreach ($ids as $name => $id) {
            $version = $this->graph->version($name);
            $label = $version !== '' ? $name . '<br/>' . $version : $name;
            $out .= sprintf("  %s[\"%s\"]\n", $id, $this->esc($label));
        }
        sort($edges);
        foreach (array_unique($edges) as $edge) {
            [$from, $to] = explode("\0", $edge, 2);
            if (!isset($ids[$from]) || !isset($ids[$to])) {
                continue;
            }
            $out .= sprintf("  %s --> %s\n", $ids[$from], $ids[$to]);
        }

        // Styling classes.
        $devs = [];
        $plats = [];
        foreach ($ids as $name => $id) {
            if ($this->graph->isDev($name)) {
                $devs[] = $id;
            } elseif ($this->graph->isPlatformName($name)) {
                $plats[] = $id;
            }
        }
        $out .= "  classDef dev fill:#fde0e0,stroke:#c00,color:#300;\n";
        $out .= "  classDef platform fill:#e0e8fd,stroke:#05c,color:#003;\n";
        if ($devs !== []) {
            $out .= '  class ' . implode(',', $devs) . " dev;\n";
        }
        if ($plats !== []) {
            $out .= '  class ' . implode(',', $plats) . " platform;\n";
        }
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
        return str_replace(['"', '#'], ['&quot;', '&#35;'], $s);
    }
}
