<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\Carve\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TitleHeadingTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function linkedHeadings(): array
    {
        return [
            'reference link' => ["= One\n\n[Go][One] [One][]", ['<div id="One">', '<a href="#One">Go</a> <a href="#One">One</a>']],
            'cross-reference' => ["= One /big/\n\n</#One-big>", ['<div id="One-big">', '<a href="#One-big">One big</a>']],
            'reference with a later twin' => ["= One\n\n[Go][One] </#One>\n\n== One", ['<a href="#One">Go</a> <a href="#One">One</a>', '<section id="One-2">']],
            'authored definition' => ["= One\n\n[Go][y]\n\n{.c}\n[y]: #One", ['<a href="#One" class="c">Go</a>']],
            'reference in a title and a note' => ["= One\n\n::: note \"</#One>\"\nBody[^x]\n:::\n\n[^x]: [Go][One]", ['<a href="#One">One</a>', '<a href="#One">Go</a>']],
            'generated id' => ["= Über uns\n\n- [Go](#%C3%9Cber-uns)", ['<div id="Über-uns">']],
            'explicit id' => ["{#intro}\n= One\n\n[Go](#intro)", ['<div id="intro">']],
            'link in a caption' => ["= One\n\n![Alt](a.png)\n^ See [Go](#One)", ['<div id="One">']],
            'numbered id of a later heading' => ["= One\n\n[Go](#One-2)\n\n== One", ['<section id="One-2">']],
            'numbered id of a heading with other text' => ["= One!\n\n[Go](#One-2)\n\n> == One", ['id="One-2"']],
            'title that is numbered itself' => ["= One\n\n{#One}\nText\n\n[Go](#One-3)\n\n== One", ['<section id="One-3">']],
            'number moved by a numbered heading' => ["= One\n\n[Go](#One-2-2)\n\n== One\n\n== One 2", ['<section id="One-2-2">']],
            'number moved by an explicit id' => ["{#intro}\n= One\n\n[Go](#intro-2)\n\n== intro", ['<section id="intro-2">']],
            'number moved by a snippet' => ['= Step' . "\n\n[Go](#Step-3)\n\n== " . '{{ $foo }}' . "\n\n== Step\n\n" . '{$foo}: Step', ['<section id="Step-3">']],
        ];
    }

    /**
     * @param string $source
     * @param list<string> $expected
     */
    #[DataProvider('linkedHeadings')]
    public function testLinksWorkWithoutTheHeading(string $source, array $expected): void
    {
        $html = PageSite::body($source);

        $this->assertStringNotContainsString('<h1>One', substr($html, (int)strpos($html, '<main>')));
        foreach ($expected as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function neededHeadings(): array
    {
        return [
            'linked id inside the heading' => ["= One [part]{#in}\n\n[Go](#in)", '<span id="in">part</span>'],
            'title with a snippet' => ['= Step {{ $n }}' . "\n\n[Go](#Step-2)\n\n== Step\n\n" . '{$n}: 2', '<section id="Step-2">' . "\n  <h1>"],
            'cross-reference as the title' => ["= </#Two>\n\n== Two", '<h1><a href="#Two">Two</a></h1>'],
            'footnote' => ["= One[^x]\n\nBody.\n\n[^x]: Important.", '<p>Important.'],
            'inline footnote' => ["= One^[Important.]\n\nBody.", '<p>Important.'],
        ];
    }

    #[DataProvider('neededHeadings')]
    public function testHeadingStaysWhenItsContentWouldBeLost(string $source, string $expected): void
    {
        $this->assertStringContainsString($expected, PageSite::body($source));
    }

    public function testUnlinkedHeadingLeavesNothingBehind(): void
    {
        $html = PageSite::body("{#intro}\n= Step\n\n[Top](#) [Go](#Other) and [out](https://example.com/#intro)\n\n== Other");

        $this->assertStringContainsString('<title>Step</title>', $html);
        $this->assertStringNotContainsString('id="intro"', $html);
    }

    public function testCommentsMayPrecedeTheTitle(): void
    {
        $html = PageSite::body("%% intro\n\n%%%\nmore\n%%%\n= Heading\n\nBody");

        $this->assertStringContainsString('<title>Heading</title>', $html);
        $this->assertSame(1, substr_count($html, '<h1>'));
        $this->assertStringContainsString("<main><p>Body</p>\n</main>", $html);
    }

    /**
     * @return array<string, array{string, string, \MarkupCarve\Carve\Options|null}>
     */
    public static function titles(): array
    {
        return [
            'typography on' => ['A -- *"B"*', 'A – “B”', null],
            'typography off' => ['A -- *"B"*', 'A -- "B"', new Options(smartTypography: false)],
            'symbol' => [':heart: a *:heart:*', '♥ a ♥', new Options(symbols: ['heart' => '♥'])],
            'HTML symbol' => [':heart: a', '♥ a', new Options(symbols: ['heart' => '<b>&hearts;</b>'])],
            'symbol without text' => [':heart: a', ':heart: a', new Options(symbols: ['heart' => '<img src="h.png">'])],
            'unknown symbol' => [':heart: a', ':heart: a', null],
            'image and code' => ['a ![alt](i.png) `c`', 'a alt c', null],
            'footnote' => ['a^[:heart: note]', 'a', null],
        ];
    }

    #[DataProvider('titles')]
    public function testTitleReadsAsRendered(string $heading, string $title, ?Options $options): void
    {
        $this->assertStringContainsString("<title>$title</title>", PageSite::body("= $heading\n\nBody", $options));
    }
}
