<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Formatters;

use SenLtd\ComposerGraph\Graph;

/**
 * ASCII indented tree, like `composer show --tree` but smaller and scriptable.
 *
 *   vendor/package ^1.2 (1.2.5)
 *   ├── dep/one ^2.0 (2.0.3)
 *   │   └── ext-mbstring *
 *   └── dep/two ^1.0 (1.0.0) [dev]
 */
final class TreeFormatter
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
        if ($roots === []) {
            return "(no packages)\n";
        }
        $out = '';
        foreach ($roots as $i => $root) {
            $out .= $this->renderSubtree($root, '', true);
            if ($i < count($roots) - 1) {
                $out .= "\n";
            }
        }
        return $out;
    }

    private function renderSubtree(string $start, string $prefix, bool $isRoot): string
    {
        $buf = '';
        $this->render($start, 0, [], $prefix, $isRoot, $buf, true);
        return $buf;
    }

    /** @param list<string> $path */
    private function render(
        string $name,
        int $depth,
        array $path,
        string $prefix,
        bool $isLast,
        string &$buf,
        bool $isRoot,
    ): void {
        $label = $this->label($name);
        if ($isRoot) {
            $buf .= $label . "\n";
        } else {
            $connector = $isLast ? '└── ' : '├── ';
            $buf .= $prefix . $connector . $label . "\n";
        }
        if (in_array($name, $path, true)) {
            $buf .= $prefix . ($isRoot ? '' : ($isLast ? '    ' : '│   ')) . "    (cycle)\n";
            return;
        }
        if ($depth >= $this->maxDepth) {
            return;
        }
        $children = $this->graph->edgesFrom($name);
        $path[] = $name;
        $childPrefix = $isRoot ? '' : $prefix . ($isLast ? '    ' : '│   ');
        $n = count($children);
        foreach ($children as $i => $child) {
            $this->render($child, $depth + 1, $path, $childPrefix, $i === $n - 1, $buf, false);
        }
    }

    private function label(string $name): string
    {
        $version = $this->graph->version($name);
        $tag = '';
        if ($this->graph->isDev($name)) {
            $tag = ' [dev]';
        } elseif ($this->graph->isPlatformName($name)) {
            $tag = ' [platform]';
        }
        if ($version === '') {
            return $name . $tag;
        }
        return sprintf('%s %s%s', $name, $version, $tag);
    }
}
