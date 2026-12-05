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
    private const array Formats = [
        '' => 'yaml',
        'yaml' => 'yaml',
        'yml' => 'yaml',
        'json' => 'json',
    ];

    public function __construct(
        private readonly Serde $serde = new SerdeCommon(),
    ) {}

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

        $tree->children = $children;

        return new CarveDocument($page, $tree);
    }

    private function metadata(Node $frontmatter): ?CarvePage
    {
        $format = self::Formats[strtolower((string)($frontmatter->f['format'] ?? ''))] ?? null;
        $value = trim((string)($frontmatter->f['value'] ?? ''));
        if ($format === null || $value === '') {
            return null;
        }

        return $this->serde->deserialize($value, from: $format, to: CarvePage::class);
    }
}
