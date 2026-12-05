<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\Serde\Serde;
use Crell\Serde\SerdeCommon;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Node;

class CarvePageLoader
{
    /**
     * Frontmatter format names Serde can read; an unnamed block is YAML, as in MiDy's Markdown pages.
     */
    private const array FORMATS = [
        '' => 'yaml',
        'yaml' => 'yaml',
        'yml' => 'yaml',
        'json' => 'json',
    ];

    public function __construct(
        private readonly Serde $serde = new SerdeCommon(),
    ) {
    }

    public function load(string $file): ?CarveDocument
    {
        $source = @file_get_contents($file);
        if ($source === false) {
            return null;
        }

        $tree = Carve::parse($source);
        $children = $tree->children ?? [];

        $page = new CarvePage();
        if ($children && $children[0]->type === 'frontmatter') {
            $page = $this->metadata($children[0]) ?? $page;
            array_shift($children);
        }

        // Without a frontmatter title, a leading level-1 heading is the title, as MiDy does for Markdown.
        if ($page->title === null && $children && $children[0]->type === 'heading' && ($children[0]->f['level'] ?? 0) === 1) {
            $page->title = Carve::plainText($children[0]);
            array_shift($children);
        }

        // `excerpt` is the key carve-press and wp-carve read.
        $excerpt = $page->other['excerpt'] ?? null;
        if ($page->summary === null && is_string($excerpt) && $excerpt !== '') {
            $page->summary = $excerpt;
        }
        if ($page->summary === null) {
            $page->summary = $this->regionSummary($source);
        }

        $tree->children = $children;

        return new CarveDocument($page, $tree);
    }

    /**
     * The plain text of a `%% #region summary` region: the teaser stays in the body, and the markers render nothing.
     */
    private function regionSummary(string $source): ?string
    {
        if (!str_contains($source, '#region summary')) {
            return null;
        }
        $range = Carve::selectIncludeRegion($source, 'summary', 'carve');
        if (!$range['ok'] || $range['end'] < $range['start']) {
            return null;
        }
        $lines = array_slice(explode("\n", $source), $range['start'] - 1, $range['end'] - $range['start'] + 1);
        $blocks = Carve::parse(implode("\n", $lines))->children ?? [];
        $text = implode(' ', array_map(static fn (Node $block): string => Carve::plainText($block), $blocks));

        return trim((string)preg_replace('/\s+/u', ' ', $text)) ?: null;
    }

    private function metadata(Node $frontmatter): ?CarvePage
    {
        $format = $frontmatter->f['format'] ?? '';
        $format = is_string($format) ? self::FORMATS[strtolower($format)] ?? null : null;
        $value = $frontmatter->f['value'] ?? '';
        $value = is_string($value) ? trim($value) : '';
        if ($format === null || $value === '') {
            return null;
        }

        return $this->serde->deserialize($value, from: $format, to: CarvePage::class);
    }
}
