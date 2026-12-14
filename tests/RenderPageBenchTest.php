<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\MiDy\Benchmarks\RenderPageBench;
use PHPUnit\Framework\TestCase;

final class RenderPageBenchTest extends TestCase
{
    public function testBenchmarkUsesMatchingTwoThousandWordPages(): void
    {
        $benchmark = new RenderPageBench();
        $benchmark->setUp();

        $routes = dirname(__DIR__) . '/_bench-run-' . getmypid() . '/routes';
        $carve = file_get_contents($routes . '/page.crv');
        $markdown = file_get_contents($routes . '/page.md');

        $this->assertSame($carve, $markdown);
        $this->assertIsString($carve);
        $body = substr($carve, strlen("# Bench page\n\n"));
        $this->assertCount(2000, preg_split('/\s+/', trim($body)) ?: []);

        $benchmark->benchCarvePage();
        $benchmark->benchMarkdownPage();
    }
}
