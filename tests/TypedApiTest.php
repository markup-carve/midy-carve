<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use Latte\Runtime\FilterInfo;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Option\HeadingIds;
use MarkupCarve\Carve\Options;
use MarkupCarve\MiDy\CarveLatteExtension;
use MarkupCarve\MiDy\CarvePageLoader;
use PHPUnit\Framework\TestCase;

class TypedApiTest extends TestCase
{
    public function testPublishedTypedTreeAndOptionsRenderThroughPublicEntries(): void
    {
        $document = (new CarvePageLoader())->load(__DIR__ . '/fixtures/pages/typed-api.crv');
        $this->assertNotNull($document);
        $this->assertSame('3.0', $document->body->astVersion);
        $this->assertSame('Sample page', $document->page->title);

        $options = new Options(headingIds: HeadingIds::Lower);
        $html = Carve::render($document->body, $options);
        $this->assertStringContainsString('<section id="section">', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('→ ⇔ &lt;=&gt;', $html);
        $this->assertStringContainsString('<pre><code class="language-txt">', $html);

        $filter = new CarveLatteExtension($options);
        $this->assertStringContainsString(
            '<section id="filter-heading">',
            (string)$filter->carveFilter(new FilterInfo('html'), '== Filter heading'),
        );
    }
}
