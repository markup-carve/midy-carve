<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Node;

/**
 * A parsed .crv file: its metadata and the tree that renders the body.
 */
final readonly class CarveDocument
{
    public function __construct(
        public CarvePage $page,
        public Node $body,
    ) {}
}
