<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Extension\Name;
use MarkupCarve\Carve\Extension\SmartQuotes;
use MarkupCarve\Carve\Option\RenderProfile;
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
            'generated id' => ["= Über uns\n\n- [Go](#%C3%9Cber-uns)", ['<div id="Über-uns">']],
            'explicit id' => ["{#intro}\n= One\n\n[Go](#intro)", ['<div id="intro">']],
            'link in a caption' => ["= One\n\n![Alt](a.png)\n^ See [Go](#One)", ['<div id="One">']],
            'numbered id of a later heading' => ["= One\n\n[Go](#One-2)\n\n== One", ['<section id="One-2">']],
            'numbered id of a heading with other text' => ["= One!\n\n[Go](#One-2)\n\n> == One", ['id="One-2"']],
            'title that is numbered itself' => ["= One\n\n{#One}\nText\n\n[Go](#One-3)\n\n== One", ['<section id="One-3">']],
            'number moved by a numbered heading' => ["= One\n\n[Go](#One-2-2)\n\n== One\n\n== One 2", ['<section id="One-2-2">']],
            'number moved by an explicit id' => ["{#intro}\n= One\n\n[Go](#intro-2)\n\n== intro", ['<section id="intro-2">']],
            'numbered reference in a snippet' => ['= Step' . "\n\n" . '{{ $foo }}' . "\n\n== Step\n\n" . '{$foo}: </#Step-2>', ['<a href="#Step-2">Step</a>']],
            'authored number in another form' => ["= Café\n\n[Go](#Café-2)\n\n== Café\n\n{id=\"Cafe\u{301}-2\"}\n== Next", ['<section id="Café-2">']],
            'authored number in another form after a snippet reference' => ["= Café\n\n" . '{{ $foo }}' . "\n\n== Café\n\n{id=\"Cafe\u{301}-2\"}\n== Next\n\n" . '{$foo}: ' . "</#Cafe\u{301}-2>", ['<div id="Café">', '<a href="#Café-2">Café</a>', '<section id="Café-2">']],
            'cross-reference to a heading with a snippet' => ['= Step' . "\n\n</#Step-2>\n\n== " . '{{ $foo }}' . "\n\n" . '{$foo}: Step', ['<a href="#Step-2">Step</a>', '<section id="Step-2">']],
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
            'cross-reference in a heading' => ["= One\n\n== </#One>\n\n[Go](#s)", '<section id="s">'],
            'cross-reference in a numbered caption' => ["= One\n\n![A](a.png)\n^ Figure </#One> #. First\n\n![B](b.png)\n^ Figure #. Second", 'Figure 2. Second'],
            'reference in a snippet' => ["= One\n\n[Go](#One) " . '{{ $foo }}' . "\n\n" . '{$foo}: </#One>', '<a href="#One">Go</a> <a href="#One">One</a>'],
            'reference to a title with a snippet' => ['= Step {{ $n }}' . "\n\n</#Step-2>\n\n" . '{$n}: 2', '<a href="#Step-2">Step 2</a>'],
            'decomposed id' => ["{id=\"Cafe\u{301}\"}\n= One\n\n" . '{{ $foo }}' . "\n\n" . '{$foo}: ' . "</#Cafe\u{301}>", '">One</a>'],
            'number after an id inside the heading' => ["= One [part]{#in}\n\n[Go](#in-2)\n\n== in", '<section id="in-2">'],
            'title with a snippet' => ['= Step {{ $n }}' . "\n\nBody\n\n" . '{$n}: 2', '<h1>Step 2</h1>'],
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

    /**
     * @return array<string, array{string, string, \MarkupCarve\Carve\Options|null}>
     */
    public static function references(): array
    {
        return [
            'reference link' => ["= One\n\n[Go][One]", '<p><a href="#One">Go</a></p>', null],
            'cross-reference' => ["= One\n\n</#One>", '<p><a href="#One">One</a></p>', null],
            'explicit id in another form' => ["{id=\"Café\"}\n= One\n\n</#Cafe\u{301}>", '<p><a href="#Café">One</a></p>', null],
            'later heading with the same text' => ["= One\n\n[Go][One] </#One-2>\n\n== One", '<p><a href="#One">Go</a> <a href="#One-2">One</a></p>', null],
            'other references' => ["= One\n\n</#One> </#Two> [Go][Two]\n\n== Two", '<p><a href="#One">One</a> <a href="#Two">Two</a> <a href="#Two">Go</a></p>', null],
            'reference link in a heading' => ["= One\n\n== [Go][One]", '<h2><a href="#One">Go</a></h2>', null],
            'definition with a tooltip' => ["= One\n\n[Go][top]\n\n[top]: #One \"Up\"", '<a href="#One" title="Up">Go</a>', null],
            'definition with attributes' => ["= One\n\n[Go][top] [Next](#jump)\n\n[top]: #One {#jump .foo}", '<a href="#One" id="jump" class="foo">Go</a> <a href="#jump">Next</a>', null],
            'caption' => ["= One\n\n![Alt](a.png)\n^ See </#One>", '<figcaption>See <a href="#One">One</a></figcaption>', null],
            'list, table and footnote' => ["= One\n\n- </#One>\n\n|= A |\n| </#One> |\n\nx[^n]\n\n[^n]: </#One>", '<td><a href="#One">One</a></td>', null],
            'title of an extension' => ["= One\n\n::: details \"See </#One>\"\nBody\n:::", '<summary>See <a href="#One">One</a></summary>', new Options(extensions: [Name::Details])],
            'typography and markup' => ["{#a}\n= A -- *\"B\"* :x:\n\n</#a>", '<a href="#a">A – “B” </a>', null],
            'typography off' => ["{#a}\n= A -- \"B\"\n\n</#a>", '<a href="#a">A -- "B"</a>', new Options(smartTypography: false)],
        ];
    }

    #[DataProvider('references')]
    public function testReferencesWorkWithoutTheHeading(string $source, string $expected, ?Options $options): void
    {
        $html = PageSite::body($source, $options);

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<main><div id="', $html);
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString($expected, Carve::render($source, $options));
    }

    public function testHeadingStaysWhereCarveRendersReferencesItsOwnWay(): void
    {
        $profile = PageSite::body("= One\n\n</#One>", new Options(profile: RenderProfile::Comment));
        $quotes = PageSite::body("{#a}\n= \"One\"\n\n</#a>", new Options(extensions: [SmartQuotes::bundle('de')]));

        $this->assertStringNotContainsString('<a href="#One"', $profile);
        $this->assertStringContainsString('<a href="#a">„One“</a>', $quotes);
    }

    public function testHeadingStaysForAnExtensionThatHandlesReferences(): void
    {
        $html = PageSite::body("= One\n\n[Go][One]", new Options(extensions: [Name::HeadingReference]));

        $this->assertStringContainsString('<a href="#One" class="heading-ref">Go</a>', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unrelatedLinks(): array
    {
        return [
            'top, numbered and outside' => ["{#intro}\n= Step\n\n[Top](#) [Go](#Other-2) and [out](https://example.com/#intro)\n\n== Other\n\n== Other"],
            'reference in a snippet' => ['= Step' . "\n\n" . '{{ $foo }}' . "\n\n== Other\n\n" . '{$foo}: </#Other>'],
            'authored number in decomposed form' => ["= Step [Part]{id=\"cafe\u{301}-1\"}\n\n[Go](#cafe\u{301}-2)\n\n{id=\"cafe\u{301}-2\"}\n== Next"],
            'authored number' => ["= Step [Part]{#part-1}\n\n[Go](#part-2)\n\n{#part-2}\n== Next"],
        ];
    }

    #[DataProvider('unrelatedLinks')]
    public function testUnlinkedHeadingLeavesNothingBehind(string $source): void
    {
        $html = PageSite::body($source);

        $this->assertStringContainsString('<title>Step', $html);
        $this->assertDoesNotMatchRegularExpression('/id="(Step|intro|part-1|cafe\x{301}-1)/u', $html);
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
