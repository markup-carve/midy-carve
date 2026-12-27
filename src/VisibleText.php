<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\CitationGroup;
use MarkupCarve\Carve\Ast\Node\InlineExtension;
use MarkupCarve\Carve\Ast\Node\InlineFootnote;
use MarkupCarve\Carve\Ast\Node\SmartPunctuation;
use MarkupCarve\Carve\Ast\Node\Symbol;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Options;

/**
 * The text a reader sees on the rendered page. `Carve::plainText()` omits symbols and knows no render options.
 *
 * @internal
 */
final readonly class VisibleText
{
    private Options $options;

    public function __construct(?Options $options = null)
    {
        $this->options = $options ?? Options::defaults();
    }

    public function of(Node $node): string
    {
        return Carve::plainText($this->flatten($node));
    }

    /**
     * The nodes that hold the text, with symbols and disabled typography as text nodes.
     *
     * @return list<\MarkupCarve\Carve\Ast\Node>
     */
    private function flatten(Node $node): array
    {
        if ($node instanceof Symbol) {
            $text = html_entity_decode(strip_tags($this->options->symbols[$node->name] ?? ''), ENT_QUOTES | ENT_HTML5);

            return [new Text($text === '' ? ":$node->name:" : $text)];
        }
        if ($node instanceof SmartPunctuation && !$this->options->smartTypography) {
            return [new Text($node->source)];
        }

        // The text of these is not simply that of their children, so it is left to the engine.
        $opaque = $node instanceof InlineFootnote || $node instanceof InlineExtension || $node instanceof CitationGroup;
        $children = $opaque ? null : $node->children ?? null;
        if (!is_array($children)) {
            return [$node];
        }

        $nodes = [];
        foreach ($children as $child) {
            if ($child instanceof Node) {
                array_push($nodes, ...$this->flatten($child));
            }
        }

        return $nodes;
    }
}
