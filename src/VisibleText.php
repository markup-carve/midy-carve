<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Caption;
use MarkupCarve\Carve\Ast\Node\InlineFootnote;
use MarkupCarve\Carve\Ast\Node\SmartPunctuation;
use MarkupCarve\Carve\Ast\Node\Symbol;
use MarkupCarve\Carve\Ast\NodeWalker;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Options;

/**
 * The text a reader sees on the rendered page, or, without symbols, the text Carve gives a cross-reference. `Carve::plainText()` omits symbols and knows no render options.
 *
 * @internal
 */
final readonly class VisibleText
{
    private Options $options;

    public function __construct(?Options $options = null, private bool $symbols = true)
    {
        $this->options = $options ?? Options::defaults();
    }

    public function of(Node $node): string
    {
        if ($this->symbols && $node instanceof Symbol) {
            $text = html_entity_decode(strip_tags($this->options->symbols[$node->name] ?? ''), ENT_QUOTES | ENT_HTML5);

            return $text === '' ? ":$node->name:" : $text;
        }
        if ($node instanceof SmartPunctuation) {
            return $this->options->smartTypography ? $node->glyph : $node->source;
        }

        $text = Carve::plainText($node);
        $children = array_filter(new NodeWalker($node)->children($node), static fn (Node $child): bool => !$child instanceof Caption);
        // Where the engine's text is not that of the children, as for a footnote or ruby, the engine decides.
        if ($children === [] || $node instanceof InlineFootnote || Carve::plainText($children) !== $text) {
            return $text;
        }

        return implode('', array_map($this->of(...), $children));
    }
}
