<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use Crell\MiDy\MiDy;
use DI\ContainerBuilder;
use MarkupCarve\MiDy\CarveSupport;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Serves the fixture site through a real MiDy app with CarveSupport registered.
 */
class SiteTest extends TestCase
{
    private static MiDy $app;

    public static function setUpBeforeClass(): void
    {
        $site = __DIR__ . '/fixtures/site';
        $tmp = sys_get_temp_dir() . '/midy-carve-test-' . getmypid();

        // MiDy loads templates only from under the app root, which must hold vendor/ for the core templates.
        self::$app = new class (
            appRoot: dirname(__DIR__),
            routesPath: "$site/routes",
            templatesPath: "$site/templates",
            cachePath: "$tmp/cache",
            configPath: "$tmp/configuration",
            publicPath: "$tmp/public",
            baseUrl: 'http://localhost/',
        ) extends MiDy {
            /**
             * @param \DI\ContainerBuilder<\DI\Container> $containerBuilder
             */
            protected function extendContainer(ContainerBuilder $containerBuilder): void
            {
                CarveSupport::register($containerBuilder);
            }
        };
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'carve page' => ['/about', '<p>Some <strong>strong</strong> text.</p>'],
            'carve title' => ['/about', '<h1>About</h1>'],
            'markdown page' => ['/', '<p>Markdown keeps working.</p>'],
            'filter' => ['/filter', '<p>Via the <strong>filter</strong>.</p>'],
            'region summary in listing' => ['/blog', '<article data-path="/blog/post">The teaser.</article>'],
            'region in post body' => ['/blog/post', '<p>The teaser.</p>'],
            'explicit carve variant' => ['/collision.crv', '<p>Carve variant.</p>'],
            'explicit markdown variant' => ['/collision.md', '<p>Markdown variant.</p>'],
        ];
    }

    #[DataProvider('pages')]
    public function testPage(string $path, string $expected): void
    {
        $response = self::$app->handle(new Psr17Factory()->createServerRequest('GET', "http://localhost$path"));
        $body = (string)$response->getBody();

        $this->assertSame(200, $response->getStatusCode(), $body);
        $this->assertStringContainsString($expected, $body);
    }

    public function testSharedPathServesOneVariant(): void
    {
        $response = self::$app->handle(new Psr17Factory()->createServerRequest('GET', 'http://localhost/collision'));
        $body = (string)$response->getBody();

        $this->assertSame(200, $response->getStatusCode(), $body);
        $this->assertTrue(
            str_contains($body, '<p>Carve variant.</p>') || str_contains($body, '<p>Markdown variant.</p>'),
            $body,
        );
    }
}
