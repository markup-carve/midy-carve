<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\Serde\Serde;
use Crell\Serde\SerdeCommon;
use DateTimeInterface;
use MarkupCarve\Carve\Ast\Attributed;
use MarkupCarve\Carve\Ast\BlockContent;
use MarkupCarve\Carve\Ast\InlineContent;
use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Caption;
use MarkupCarve\Carve\Ast\Node\CodeBlock;
use MarkupCarve\Carve\Ast\Node\Comment;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Ast\Node\FootnoteRef;
use MarkupCarve\Carve\Ast\Node\Frontmatter;
use MarkupCarve\Carve\Ast\Node\Heading;
use MarkupCarve\Carve\Ast\Node\InlineFootnote;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Ast\Node\Xref;
use MarkupCarve\Carve\Ast\NodeWalker;
use MarkupCarve\Carve\Ast\Value\Attributes;
use MarkupCarve\Carve\Ast\Value\Position;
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

    private readonly VisibleText $visibleText;

    public function __construct(
        private readonly Serde $serde = new SerdeCommon(),
        private readonly bool $keepTitleHeading = false,
        private readonly ?Options $renderOptions = null,
    ) {
        // Carve::parse() rejects options that only the renderer reads.
        $this->parseOptions = $renderOptions === null ? null : new Options(
            extensions: $renderOptions->extensions,
            headingIds: $renderOptions->headingIds,
            includes: $renderOptions->includes,
        );
        $this->visibleText = new VisibleText($renderOptions);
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
        $first = array_find_key($children, static fn (BlockContent $block): bool => !$block instanceof Comment);
        $heading = $first === null ? null : $children[$first];
        if ($page->title === null && $heading instanceof Heading && $heading->level === 1) {
            $page->title = trim($this->visibleText->of($heading));
            if (!$this->keepTitleHeading && !$this->bodyNeeds($heading, $tree, $source)) {
                unset($children[$first]);
                $children = array_values($children);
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
     * Whether the page loses a footnote, visible text or the target of a link without its title heading.
     */
    private function bodyNeeds(Heading $heading, Document $tree, string $source): bool
    {
        $targets = ['#' . $heading->generatedId => true];
        foreach (new NodeWalker($heading)->all() as $node) {
            // The text of a cross-reference is known only when rendering, so the title lacks it.
            if ($node instanceof FootnoteRef || $node instanceof InlineFootnote || $node instanceof Xref) {
                return true;
            }
            if ($node instanceof Attributed) {
                $targets['#' . $node->attributes()?->id] = true;
            }
        }

        // Without includes, a link into the page needs one of these in its source.
        if ($this->parseOptions?->includes === null && !str_contains($source, '#') && !str_contains($source, '][')) {
            return false;
        }

        $links = $headings = [];
        $this->collect($tree->children, $links, $headings);
        unset($targets['#']);

        if (array_intersect_key($links, $targets) !== []) {
            return true;
        }

        // Rendering is expensive, and only a numbered heading or a snippet in a heading can make a difference.
        $numbered = array_filter($headings, static fn (Heading $other): bool => preg_match('/-\d+$/D', (string)$other->generatedId) === 1 && isset($links["#$other->generatedId"]));

        return ($numbered !== [] || ($links !== [] && str_contains($source, '{{'))) && $this->renumbers($heading, $tree, $links);
    }

    /**
     * Whether a link leads to the title or to a later heading whose id changes once the title heading is gone.
     *
     * @param \MarkupCarve\Carve\Ast\Node\Heading $title
     * @param \MarkupCarve\Carve\Ast\Node\Document $tree
     * @param array<string, true> $links
     */
    private function renumbers(Heading $title, Document $tree, array $links): bool
    {
        $rest = array_values(array_filter($tree->children, static fn (BlockContent $block): bool => $block !== $title));
        $after = $this->renderedIds($tree->withChildren($rest));
        foreach ($this->renderedIds($tree) as $index => $id) {
            // The title is the first heading.
            if ($id !== null && isset($links["#$id"]) && ($index === 0 || $id !== ($after[$index - 1] ?? null))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string|null>
     */
    private function renderedIds(Document $tree): array
    {
        $links = $headings = [];
        $this->collect(Carve::renderView($tree, $this->renderOptions)->tree()->children, $links, $headings);

        return array_map(static fn (Heading $heading): ?string => $heading->generatedId, $headings);
    }

    /**
     * Reads every property, because links also sit in titles, captions and cells; NodeWalker is several times slower.
     *
     * @param object|array<mixed> $value
     * @param array<string, true> $links
     * @param list<\MarkupCarve\Carve\Ast\Node\Heading> $headings
     */
    private function collect(object|array $value, array &$links, array &$headings): void
    {
        if ($value instanceof Heading) {
            $headings[] = $value;
        } elseif (($value instanceof Link || $value instanceof Xref) && str_starts_with($value->href ?? '', '#')) {
            $links[rawurldecode((string)$value->href)] = true;
        }
        foreach (is_array($value) ? $value : get_object_vars($value) as $part) {
            if (is_array($part) || (is_object($part) && !$part instanceof Text && !$part instanceof Position && !$part instanceof Attributes)) {
                $this->collect($part, $links, $headings);
            }
        }
    }

    /**
     * The plain text of a `%% #region summary` region: the teaser stays in the body, and the markers render nothing.
     */
    private function regionSummary(string $source): ?string
    {
        if (!str_contains($source, '#region')) {
            return null;
        }
        $range = Carve::includeRegion($source, 'summary');
        if (!$range->ok || $range->end < $range->start) {
            return null;
        }
        $blocks = Carve::parse($range->text, $this->parseOptions)->children;
        $text = implode(' ', array_map(fn (BlockContent $block): string => $block instanceof Node ? $this->blockText($block) : '', $blocks));
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : $text;
    }

    /**
     * The text of a block, with a space between list items, table cells and other blocks inside it.
     */
    private function blockText(Node $node): string
    {
        if ($node instanceof CodeBlock) {
            return $node->value;
        }

        $blocks = array_filter(
            new NodeWalker($node)->children($node),
            static fn (Node $child): bool => !$child instanceof InlineContent && !$child instanceof Caption,
        );

        return $blocks === [] ? $this->visibleText->of($node) : implode(' ', array_map($this->blockText(...), $blocks));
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
