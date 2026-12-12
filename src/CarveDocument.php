<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use MarkupCarve\Carve\Ast\Node\Document;

/**
 * A parsed .crv file: its metadata and the tree that renders the body.
 */
final readonly class CarveDocument
{
    public function __construct(public CarvePage $page, public Document $body)
    {
    }
}
