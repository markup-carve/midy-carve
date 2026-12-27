<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\Carve\Extension\Name;
use MarkupCarve\Carve\Include\IncludeResponse;
use MarkupCarve\Carve\Option\Includes;
use MarkupCarve\Carve\Options;
use PHPUnit\Framework\TestCase;

class PageOptionsTest extends TestCase
{
    public function testParserOptionsApplyToServedPages(): void
    {
        $html = PageSite::body("{{ part.crv }}\n\n```mermaid\ngraph TD\n```\n\n== Part\n", new Options(
            extensions: [Name::Mermaid],
            headingShift: 1,
            includes: new Includes(static fn (): IncludeResponse => new IncludeResponse('Included.', 'part.crv'), 'index.crv'),
        ));

        $this->assertStringContainsString('<p>Included.</p>', $html);
        $this->assertStringContainsString('<pre class="mermaid"', $html);
        $this->assertStringContainsString('<h3>Part</h3>', $html);
    }
}
