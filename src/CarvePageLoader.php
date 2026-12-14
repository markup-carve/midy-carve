<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\Serde\Serde;
use Crell\Serde\SerdeCommon;
use DateTimeInterface;
use MarkupCarve\Carve\Ast\BlockContent;
use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Frontmatter;
use MarkupCarve\Carve\Ast\Node\Heading;
use MarkupCarve\Carve\Carve;
use PhpCollective\Toml\Toml;
use PhpCollective\Toml\TomlVersion;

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
        private readonly bool $keepTitleHeading = false,
    ) {
    }

    public function load(string $file): ?CarveDocument
    {
        $source = @file_get_contents($file);
        if ($source === false) {
            return null;
        }

        $tree = Carve::parse($source);
        $children = $tree->children;

        $page = new CarvePage();
        if ($children && $children[0] instanceof Frontmatter) {
            $page = $this->metadata($children[0]) ?? $page;
            array_shift($children);
        }

        // Without a frontmatter title, a leading level-1 heading is the title, as MiDy does for Markdown.
        if ($page->title === null && $children && $children[0] instanceof Heading && $children[0]->level === 1) {
            $page->title = Carve::plainText($children[0]);
            if (!$this->keepTitleHeading) {
                array_shift($children);
            }
        }

        // `excerpt` is the key carve-press and wp-carve read.
        $excerpt = $page->other['excerpt'] ?? null;
        if ($page->summary === null && is_string($excerpt) && $excerpt !== '') {
            $page->summary = $excerpt;
        }
        if ($page->summary === null) {
            $page->summary = $this->regionSummary($source);
        }

        return new CarveDocument($page, $tree->withChildren($children));
    }

    /**
     * The plain text of a `%% #region summary` region: the teaser stays in the body, and the markers render nothing.
     */
    private function regionSummary(string $source): ?string
    {
        if (!str_contains($source, '#region summary')) {
            return null;
        }
        $range = Carve::includeRegion($source, 'summary');
        if (!$range->ok || $range->end < $range->start) {
            return null;
        }
        $blocks = Carve::parse($range->text)->children;
        $text = implode(' ', array_map(static fn (BlockContent $block): string => $block instanceof Node ? Carve::plainText($block) : '', $blocks));

        return trim((string)preg_replace('/\s+/u', ' ', $text)) ?: null;
    }

    private function metadata(Frontmatter $frontmatter): ?CarvePage
    {
        if (strtolower($frontmatter->format) === 'toml') {
            return $this->tomlMetadata(trim($frontmatter->value));
        }

        $format = self::FORMATS[strtolower($frontmatter->format)] ?? null;
        $value = trim($frontmatter->value);
        if ($format === null || $value === '') {
            return null;
        }

        return $this->serde->deserialize($value, from: $format, to: CarvePage::class);
    }

    private function tomlMetadata(string $value): ?CarvePage
    {
        if ($value === '' || !class_exists(Toml::class)) {
            return null;
        }

        $metadata = Toml::decode($value, TomlVersion::V10);
        foreach (['publishDate', 'lastModifiedDate'] as $dateField) {
            if (($metadata[$dateField] ?? null) instanceof DateTimeInterface) {
                $metadata[$dateField] = $metadata[$dateField]->format(DateTimeInterface::ATOM);
            }
        }

        return $this->serde->deserialize($metadata, from: 'array', to: CarvePage::class);
    }
}
