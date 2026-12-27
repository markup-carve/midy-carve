<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Ast\Node\Heading;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\Node\SnippetDefinition;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Ast\Node\Xref;
use MarkupCarve\Carve\Ast\Value\Attributes;
use MarkupCarve\Carve\Ast\Value\Position;

/**
 * The links of a page to its own ids.
 */
final class PageLinks
{
    /**
     * @var array<string, true>
     */
    private array $links = [];

    /**
     * Targets of `[text][Heading]` and `</#Heading>`; `''` stands for one that only rendering can tell.
     *
     * @var array<string, true>
     */
    private array $references = [];

    /**
     * Ids that headings set themselves, which never change.
     *
     * @var array<string, true>
     */
    private array $authored = [];

    /**
     * @param list<\MarkupCarve\Carve\Ast\BlockContent> $blocks
     */
    public function __construct(array $blocks)
    {
        $this->collect($blocks, false);
    }

    public function any(): bool
    {
        return $this->links !== [] || $this->references !== [];
    }

    public function refersTo(string $id): bool
    {
        return isset($this->references[$id]) || isset($this->references['']);
    }

    /**
     * Whether a link leads to the id, or to a numbered id that can change once this one is free.
     */
    public function dependsOn(string $id): bool
    {
        if (isset($this->links[$id])) {
            return true;
        }
        $base = (string)preg_replace('/(-\d+)+$/D', '', $id);
        $numbered = preg_grep('/^' . preg_quote($base, '/') . '(-\d+)+$/Di', array_keys(array_diff_key($this->links, $this->authored)));

        return $numbered !== [];
    }

    /**
     * Reads every property, because links also sit in titles, captions and cells; NodeWalker is several times slower.
     *
     * @param object|array<mixed> $value
     * @param bool $snippet Whether the value is in a snippet, where references have no target yet.
     */
    private function collect(object|array $value, bool $snippet): void
    {
        if ($value instanceof Link || $value instanceof Xref) {
            $this->add($value, $snippet);
        } elseif ($value instanceof Heading && $value->attrs?->id !== null) {
            $this->authored[$value->attrs->id] = true;
        } elseif ($value instanceof SnippetDefinition) {
            $snippet = true;
        }
        foreach (is_array($value) ? $value : get_object_vars($value) as $part) {
            if (is_array($part) || (is_object($part) && !$part instanceof Text && !$part instanceof Position && !$part instanceof Attributes)) {
                $this->collect($part, $snippet);
            }
        }
    }

    private function add(Link|Xref $link, bool $snippet): void
    {
        $href = rawurldecode((string)$link->href);
        if (strlen($href) > 1 && $href[0] === '#') {
            $target = substr($href, 1);
            $this->links[$target] = true;
            if ($link->key !== null) {
                $this->references[$target] = true;
            }
        } elseif ($href === '' && $snippet && $link->key !== null) {
            $this->references[$link instanceof Xref ? $link->key : ''] = true;
        }
    }
}
