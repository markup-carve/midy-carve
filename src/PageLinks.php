<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Ast\BlockContent;
use MarkupCarve\Carve\Ast\Node;
use MarkupCarve\Carve\Ast\Node\Heading;
use MarkupCarve\Carve\Ast\Node\Link;
use MarkupCarve\Carve\Ast\Node\SnippetDefinition;
use MarkupCarve\Carve\Ast\Node\Text;
use MarkupCarve\Carve\Ast\Node\Xref;
use MarkupCarve\Carve\Ast\Value\Attributes;
use MarkupCarve\Carve\Ast\Value\NodeSlots;
use MarkupCarve\Carve\Ast\Value\Position;
use Normalizer;

/**
 * The links of a page to its own ids.
 */
final class PageLinks
{
    /**
     * Linked ids as written, each with its normalized form.
     *
     * @var array<string>
     */
    private array $links = [];

    /**
     * Targets of `[text][Heading]` and `</#Heading>`.
     *
     * @var array<string, true>
     */
    private array $references = [];

    /**
     * Targets of references that a plain link cannot replace; `''` stands for one that only rendering can tell.
     *
     * @var array<string, true>
     */
    private array $fixed = [];

    /**
     * Object ids of the nodes that are or hold a reference.
     *
     * @var array<int, true>
     */
    private array $holders = [];

    /**
     * Ids that headings set themselves, which never change.
     *
     * @var array<string, true>
     */
    private array $authored = [];

    /**
     * @param list<\MarkupCarve\Carve\Ast\BlockContent> $blocks
     */
    public function __construct(private readonly array $blocks)
    {
        $this->collect($blocks, false, false);
    }

    public function refersTo(string $id): bool
    {
        return isset($this->references[$this->normalized($id)]);
    }

    /**
     * Whether a reference to the id sits where a plain link would not do the same.
     */
    public function needsHeading(string $id): bool
    {
        return isset($this->fixed[$this->normalized($id)]) || isset($this->fixed['']);
    }

    /**
     * The blocks with plain links in place of the references to the heading, which then work without it.
     *
     * @return list<\MarkupCarve\Carve\Ast\BlockContent>
     */
    public function withoutReferences(string $id, string $title): array
    {
        if (!$this->refersTo($id)) {
            return $this->blocks;
        }
        $href = '#' . $this->normalized($id);

        return array_map(function (BlockContent $block) use ($href, $title): BlockContent {
            $new = $this->replaceIn($block, $href, $title);

            return $new instanceof BlockContent ? $new : $block;
        }, $this->blocks);
    }

    /**
     * Whether a link leads to the id, or to a numbered id that can change once this one is free.
     */
    public function dependsOn(string $id): bool
    {
        $id = $this->normalized($id);
        if (in_array($id, $this->links, true)) {
            return true;
        }
        $base = (string)preg_replace('/(-\d+)+$/D', '', $id);
        $numbered = preg_grep('/^' . preg_quote($base, '/') . '(-\d+)+$/Di', array_diff_key($this->links, $this->authored));

        return $numbered !== [];
    }

    /**
     * Reads every property, because links also sit in titles, captions and cells; NodeWalker is several times slower.
     *
     * @param object|array<mixed> $value
     * @param bool $unresolved References in a snippet have no target yet.
     * @param bool $inHeading
     *
     * @return bool Whether the value is or holds a reference.
     */
    private function collect(object|array $value, bool $unresolved, bool $inHeading): bool
    {
        $holds = false;
        if ($value instanceof Link || $value instanceof Xref) {
            $this->add($value, $unresolved, $inHeading);
            $holds = $value->key !== null;
        } elseif ($value instanceof Heading) {
            $inHeading = true;
            if ($value->attrs?->id !== null) {
                $this->authored[$value->attrs->id] = true;
            }
        } elseif ($value instanceof SnippetDefinition) {
            $unresolved = true;
        }
        foreach (is_array($value) ? $value : get_object_vars($value) as $part) {
            if (is_array($part) || (is_object($part) && !$part instanceof Text && !$part instanceof Position && !$part instanceof Attributes)) {
                $holds = $this->collect($part, $unresolved, $inHeading) || $holds;
            }
        }
        if ($holds && is_object($value)) {
            $this->holders[spl_object_id($value)] = true;
        }

        return $holds;
    }

    /**
     * Copies only what holds a replaced reference.
     *
     * @param object|array<mixed> $value
     * @param string $href
     * @param string $title
     *
     * @return ($value is array ? array<mixed> : object)
     */
    private function replaceIn(object|array $value, string $href, string $title): object|array
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_array($item) || is_object($item)) {
                    $value[$key] = $this->replaceIn($item, $href, $title);
                }
            }

            return $value;
        }
        if (!isset($this->holders[spl_object_id($value)])) {
            return $value;
        }
        if ($value instanceof NodeSlots) {
            return $this->replaceInSlots($value, $href, $title);
        }
        foreach (get_object_vars($value) as $name => $part) {
            $new = is_array($part) || is_object($part) ? $this->replaceIn($part, $href, $title) : $part;
            if ($new !== $part) {
                $value = $value->{'with' . ucfirst($name)}($new);
            }
        }
        $isReference = ($value instanceof Link || $value instanceof Xref) && $value->key !== null && $value->href !== null;

        return $isReference && $this->normalized(rawurldecode($value->href)) === $href ? $this->plainLink($value, $title) : $value;
    }

    private function replaceInSlots(NodeSlots $slots, string $href, string $title): NodeSlots
    {
        $items = [];
        foreach ($slots->items as $name => $nodes) {
            $items[$name] = [];
            foreach ($nodes as $node) {
                $new = $this->replaceIn($node, $href, $title);
                $items[$name][] = $new instanceof Node ? $new : $node;
            }
        }

        return $items === $slots->items ? $slots : new NodeSlots($items);
    }

    private function plainLink(Link|Xref $link, string $title): Link
    {
        return new Link(
            $link instanceof Link ? $link->children : [new Text($title)],
            $link->href,
            $link instanceof Link ? $link->tooltip : null,
            attrs: $link->attrs,
            data: $link->data,
            pos: $link->pos,
            segments: $link->segments,
            dir: $link->dir,
            lang: $link->lang,
        );
    }

    private function add(Link|Xref $link, bool $unresolved, bool $inHeading): void
    {
        $target = null;
        if ($link->href !== null) {
            $href = rawurldecode($link->href);
            $target = strlen($href) > 1 && $href[0] === '#' ? substr($href, 1) : null;
        } elseif ($unresolved && $link->key !== null) {
            $target = $link instanceof Xref ? $link->key : '';
        }
        if ($target === null) {
            return;
        }

        $id = $this->normalized($target);
        // Such a reference takes the first id in any form, so an authored id in another form does not settle it.
        $this->links[$link->href === null ? $id : $target] = $id;
        if ($link->key === null) {
            return;
        }
        $this->references[$id] = true;
        // The generated id of a heading leaves out the text of a cross-reference, but not that of a link.
        if ($unresolved || ($inHeading && $link instanceof Xref)) {
            $this->fixed[$id] = true;
        }
    }

    /**
     * Carve compares ids in this form.
     */
    private function normalized(string $id): string
    {
        return (string)Normalizer::normalize($id);
    }
}
