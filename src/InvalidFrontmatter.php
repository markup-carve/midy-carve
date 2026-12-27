<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use RuntimeException;
use Throwable;

/**
 * The frontmatter of a .crv file cannot be decoded or holds a value of the wrong type.
 */
final class InvalidFrontmatter extends RuntimeException
{
    public function __construct(string $file, Throwable $previous)
    {
        parent::__construct("Invalid frontmatter in $file: {$previous->getMessage()}", previous: $previous);
    }
}
