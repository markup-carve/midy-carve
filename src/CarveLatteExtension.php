<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Latte\Extension;
use Latte\Runtime\FilterInfo;
use Latte\Runtime\Html;
use MarkupCarve\Carve\Carve;

/**
 * The `|carve` filter, the Carve counterpart of MiDy's `|markdown`.
 */
class CarveLatteExtension extends Extension
{
    /**
     * @param array<string, mixed> $renderOptions
     */
    public function __construct(
        private readonly array $renderOptions = [],
    ) {}

    public function getFilters(): array
    {
        return [
            'carve' => $this->carveFilter(...),
        ];
    }

    public function carveFilter(FilterInfo $info, string $s): Html
    {
        return new Html($s === '' ? '' : Carve::render($this->dedent($s), $this->renderOptions));
    }

    private function dedent(string $s): string
    {
        $lines = explode("\n", $s);
        $indents = array_map(
            static fn(string $line): int => strlen($line) - strlen(ltrim($line, ' ')),
            array_filter($lines, static fn(string $line): bool => trim($line) !== ''),
        );
        $cut = $indents ? min($indents) : 0;

        return implode("\n", array_map(static fn(string $line): string => substr($line, $cut), $lines));
    }
}
