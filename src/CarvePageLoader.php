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
use MarkupCarve\Carve\Ast\Node\Div;
use MarkupCarve\Carve\Ast\Node\Document;
use MarkupCarve\Carve\Ast\Node\FootnoteRef;
use MarkupCarve\Carve\Ast\Node\Frontmatter;
use MarkupCarve\Carve\Ast\Node\Heading;
use MarkupCarve\Carve\Ast\Node\InlineFootnote;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\Node\SnippetDefinition;
use MarkupCarve\Carve\Ast\Node\SnippetUse;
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
            if (!$this->keepTitleHeading) {
                $children = $this->withoutHeading($first, $heading, $tree->withChildren($children), $source);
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
     * The blocks without the title heading, unless a reference needs the heading or something in it would be lost.
     * Where the page has a plain link to the heading, an empty block keeps its id.
     *
     * @return list<\MarkupCarve\Carve\Ast\BlockContent>
     */
    private function withoutHeading(int $index, Heading $heading, Document $tree, string $source): array
    {
        $inner = [];
        $snippet = false;
        foreach (new NodeWalker($heading)->all() as $node) {
            // The text of a cross-reference is known only when rendering, so the title lacks it.
            if ($node instanceof FootnoteRef || $node instanceof InlineFootnote || $node instanceof Xref) {
                return $tree->children;
            }
            $snippet = $snippet || $node instanceof SnippetUse;
            if ($node !== $heading && $node instanceof Attributed && $node->attributes()?->id !== null) {
                $inner[] = $node->attributes()->id;
            }
        }

        $children = $tree->children;
        unset($children[$index]);
        $rest = array_values($children);

        // Without includes, a link into the page needs one of these in its source.
        if ($this->parseOptions?->includes === null && !str_contains($source, '#') && !str_contains($source, '][')) {
            return $rest;
        }

        $links = $references = [];
        foreach ($rest as $block) {
            $this->collect($block, $links, $references, $snippet || $block instanceof SnippetDefinition);
        }
        $id = $heading->attrs->id ?? $heading->generatedId;
        // Carve resolves references again when it renders, and it needs the heading for that.
        if (isset($references["#$id"]) || isset($references[''])) {
            return $tree->children;
        }
        // The id of a heading with a snippet is known only when rendering.
        if ($snippet && $links !== []) {
            return $tree->children;
        }
        if (array_any($inner, fn (string $id): bool => $this->dependsOn($id, $links))) {
            return $tree->children;
        }

        return $id !== null && $this->dependsOn($id, $links) ? [new Div([], attrs: new Attributes($id)), ...$rest] : $rest;
    }

    /**
     * Whether a link leads to the id, or to a numbered id that can change once this one is free.
     *
     * @param string $id
     * @param array<string, true> $links
     */
    private function dependsOn(string $id, array $links): bool
    {
        if (isset($links["#$id"])) {
            return true;
        }
        $base = preg_replace('/(-\d+)+$/D', '', $id);

        return preg_grep('/^#' . preg_quote((string)$base, '/') . '(-\d+)+$/Di', array_keys($links)) !== [];
    }

    /**
     * Collects the targets of links inside the page. A reference that involves a snippet can have no target yet and counts as `''`.
     * Reads every property, because links also sit in titles, captions and cells; NodeWalker is several times slower.
     *
     * @param object|array<mixed> $value
     * @param array<string, true> $links
     * @param array<string, true> $references
     * @param bool $snippet
     */
    private function collect(object|array $value, array &$links, array &$references, bool $snippet): void
    {
        if ($value instanceof Link || $value instanceof Xref) {
            $target = rawurldecode((string)$value->href);
            if (str_starts_with($target, '#')) {
                $links[$target] = true;
            }
            if ($value->key !== null && ($target !== '' || $snippet)) {
                $references[$target] = true;
            }
        }
        foreach (is_array($value) ? $value : get_object_vars($value) as $part) {
            if (is_array($part) || (is_object($part) && !$part instanceof Text && !$part instanceof Position && !$part instanceof Attributes)) {
                $this->collect($part, $links, $references, $snippet);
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
