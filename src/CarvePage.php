<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\MiDy\PageTree\ParsedFrontmatter;
use Crell\Serde\Attributes\Field;
use DateTimeImmutable;

/**
 * Frontmatter of a .crv page, deserialized by Serde like MiDy's MarkdownPage.
 */
class CarvePage implements ParsedFrontmatter
{
    /**
     * @param string|null $title
     * @param string|null $summary
     * @param list<string>|null $tags
     * @param \DateTimeImmutable|null $lastModifiedDate
     * @param \DateTimeImmutable|null $publishDate
     * @param bool|null $routable
     * @param bool|null $hidden
     * @param string|null $slug
     * @param array<string, mixed> $other
     */
    public function __construct(
        public ?string $title = null,
        public ?string $summary = null,
        public ?array $tags = [],
        public ?string $slug = null,
        public ?bool $hidden = null,
        public ?bool $routable = null,
        public ?DateTimeImmutable $publishDate = null,
        public ?DateTimeImmutable $lastModifiedDate = null,
        #[Field(flatten: true)]
        public array $other = [],
    ) {
    }
}
