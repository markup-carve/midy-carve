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
use Normalizer;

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
     * @param bool $unresolved Whether references may have no target yet, because the title contains a snippet.
     */
    public function __construct(array $blocks, bool $unresolved)
    {
        $this->collect($blocks, $unresolved);
    }

    public function any(): bool
    {
        return $this->links !== [];
    }

    public function refersTo(string $id): bool
    {
        return isset($this->references[$this->normalized($id)]) || isset($this->references['']);
    }

    /**
     * Whether a link leads to the id, or to a numbered id that can change once this one is free.
     */
    public function dependsOn(string $id): bool
    {
        $id = $this->normalized($id);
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
     * @param bool $unresolved References in a snippet have no target yet.
     */
    private function collect(object|array $value, bool $unresolved): void
    {
        if ($value instanceof Link || $value instanceof Xref) {
            $this->add($value, $unresolved);
        } elseif ($value instanceof Heading && $value->attrs?->id !== null) {
            $this->authored[$this->normalized($value->attrs->id)] = true;
        } elseif ($value instanceof SnippetDefinition) {
            $unresolved = true;
        }
        foreach (is_array($value) ? $value : get_object_vars($value) as $part) {
            if (is_array($part) || (is_object($part) && !$part instanceof Text && !$part instanceof Position && !$part instanceof Attributes)) {
                $this->collect($part, $unresolved);
            }
        }
    }

    private function add(Link|Xref $link, bool $unresolved): void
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

        $target = $this->normalized($target);
        $this->links[$target] = true;
        if ($link->key !== null) {
            $this->references[$target] = true;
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
