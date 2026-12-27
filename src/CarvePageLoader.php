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
use MarkupCarve\Carve\Options;
use PhpCollective\Toml\Toml;
use PhpCollective\Toml\TomlVersion;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use UnexpectedValueException;

class CarvePageLoader
{
    /**
     * Other names of the frontmatter formats; an unnamed block is YAML, as in MiDy's Markdown pages.
     */
    private const array FORMATS = [
        '' => 'yaml',
        'yml' => 'yaml',
    ];

    private readonly ?Options $parseOptions;

    public function __construct(
        private readonly Serde $serde = new SerdeCommon(),
        private readonly bool $keepTitleHeading = false,
        ?Options $renderOptions = null,
    ) {
        // Carve::parse() rejects options that only the renderer reads.
        $this->parseOptions = $renderOptions === null ? null : new Options(
            extensions: $renderOptions->extensions,
            headingIds: $renderOptions->headingIds,
            includes: $renderOptions->includes,
        );
    }

    /**
     * @throws \MarkupCarve\MiDy\InvalidFrontmatter
     */
    public function load(string $file): ?CarveDocument
    {
        $source = @file_get_contents($file);
        if ($source === false) {
            return null;
        }

        $tree = Carve::parse($source, $this->parseOptions);
        $children = $tree->children;

        $page = new CarvePage();
        if ($children && $children[0] instanceof Frontmatter) {
            // Only a block that opens on line 1 describes the document; a later typed block does not.
            if ($children[0]->pos?->startLine === 1) {
                try {
                    $page = $this->metadata($children[0]) ?? $page;
                } catch (Throwable $e) {
                    throw new InvalidFrontmatter($file, $e);
                }
            }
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
        $blocks = Carve::parse($range->text, $this->parseOptions)->children;
        $text = implode(' ', array_map(static fn (BlockContent $block): string => $block instanceof Node ? Carve::plainText($block) : '', $blocks));

        return trim((string)preg_replace('/\s+/u', ' ', $text)) ?: null;
    }

    private function metadata(Frontmatter $frontmatter): ?CarvePage
    {
        // Trailing whitespace can belong to a YAML block scalar.
        $value = ltrim($frontmatter->value);
        $format = strtolower($frontmatter->format);
        if ($value === '') {
            return null;
        }

        $metadata = match (self::FORMATS[$format] ?? $format) {
            'yaml' => Yaml::parse($value),
            'json' => json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            'toml' => $this->decodeToml($value),
            default => null,
        };
        if ($metadata === null) {
            return null;
        }
        if (!is_array($metadata)) {
            throw new UnexpectedValueException('Expected keys with values, got a single value.');
        }

        // Serde drops an input key with the name of the flattened property.
        $other = array_intersect_key($metadata, ['other' => true]);
        $page = $this->serde->deserialize(array_diff_key($metadata, $other), from: 'array', to: CarvePage::class);
        $page->other = $other + $page->other;
        unset($page->other[CarveFileParser::INVALID]);
        // MiDy stores these as JSON and would fail for the whole folder.
        json_encode([$page->tags, $page->other], JSON_THROW_ON_ERROR);

        return $page;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeToml(string $value): ?array
    {
        if (!class_exists(Toml::class)) {
            return null;
        }

        $metadata = Toml::decode($value, TomlVersion::V10);
        foreach (['publishDate', 'lastModifiedDate'] as $dateField) {
            if (($metadata[$dateField] ?? null) instanceof DateTimeInterface) {
                $metadata[$dateField] = $metadata[$dateField]->format('Y-m-d\TH:i:s.uP');
            }
        }

        return $metadata;
    }
}
