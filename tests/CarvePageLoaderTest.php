<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\Carve\Carve;
use MarkupCarve\MiDy\CarveDocument;
use MarkupCarve\MiDy\CarvePageLoader;
use PHPUnit\Framework\TestCase;

class CarvePageLoaderTest extends TestCase
{
    public function testYamlFrontmatter(): void
    {
        $document = $this->load('yaml');

        $this->assertSame('YAML page', $document->page->title);
        $this->assertSame('From the frontmatter.', $document->page->summary);
        $this->assertSame(['a', 'b'], $document->page->tags);
        $this->assertTrue($document->page->hidden);
        $this->assertSame('value', $document->page->other['custom'] ?? null);
        $this->assertSame('<p>Body.</p>', Carve::render($document->body));
    }

    public function testJsonFrontmatter(): void
    {
        $document = $this->load('json');

        $this->assertSame('JSON page', $document->page->title);
        $this->assertSame(['x'], $document->page->tags);
    }

    public function testTomlFrontmatter(): void
    {
        $document = $this->load('toml');

        $this->assertSame('TOML page', $document->page->title);
        $this->assertSame('<p>Body.</p>', Carve::render($document->body));
    }

    public function testTomlDatesAndOtherMetadata(): void
    {
        $document = $this->load('toml-metadata');

        $this->assertSame('Dated page', $document->page->title);
        $this->assertSame(['carve', 'toml'], $document->page->tags);
        $this->assertTrue($document->page->hidden);
        $this->assertSame('custom value', $document->page->other['custom'] ?? null);
        $this->assertSame('2026-12-01T10:00:00+00:00', $document->page->publishDate?->format(DATE_ATOM));
        $this->assertSame('2026-12-02T12:30:00+02:00', $document->page->lastModifiedDate?->format(DATE_ATOM));
        $this->assertSame('<p>Body.</p>', Carve::render($document->body));
    }

    public function testTomlFractionalDatetime(): void
    {
        $document = $this->load('toml-fractional');

        $this->assertSame('2026-12-01T10:00:00.123456+00:00', $document->page->publishDate?->format('Y-m-d\TH:i:s.uP'));
    }

    public function testLeadingHeadingBecomesTitle(): void
    {
        $document = $this->load('heading');

        $this->assertSame('Heading title', $document->page->title);
        $this->assertSame('<p>Body.</p>', Carve::render($document->body));
    }

    public function testLeadingHeadingCanRemainInBody(): void
    {
        $document = new CarvePageLoader(keepTitleHeading: true)->load(__DIR__ . '/fixtures/pages/heading.crv');
        $this->assertNotNull($document);
        $this->assertSame('Heading title', $document->page->title);
        $this->assertStringContainsString('<h1>Heading title</h1>', Carve::render($document->body));
    }

    public function testLaterHeadingIsNoTitle(): void
    {
        $document = $this->load('later-heading');

        $this->assertNull($document->page->title);
        $this->assertStringContainsString('<h1>Not a title</h1>', Carve::render($document->body));
    }

    public function testSummaryRegionStaysInBody(): void
    {
        $document = $this->load('region');

        $this->assertSame('First paragraph. Second paragraph.', $document->page->summary);
        $this->assertSame(
            "<p>First <strong>paragraph</strong>.</p>\n<p>Second paragraph.</p>\n<p>Body.</p>",
            Carve::render($document->body),
        );
    }

    public function testExcerptKeyIsSummary(): void
    {
        $this->assertSame('From the excerpt key.', $this->load('excerpt')->page->summary);
    }

    public function testRulesAndTablesAreNoFrontmatter(): void
    {
        $document = $this->load('rules');

        $this->assertNull($document->page->title);
        $this->assertStringContainsString('<hr>', Carve::render($document->body));
    }

    public function testMissingFile(): void
    {
        $this->assertNull(new CarvePageLoader()->load(__DIR__ . '/fixtures/pages/missing.crv'));
    }

    private function load(string $name): CarveDocument
    {
        $document = new CarvePageLoader()->load(__DIR__ . "/fixtures/pages/$name.crv");
        $this->assertNotNull($document);

        return $document;
    }
}
