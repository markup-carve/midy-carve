<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Benchmarks;

use Crell\MiDy\MiDy;
use DI\ContainerBuilder;
use MarkupCarve\MiDy\CarveSupport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @BeforeMethods({"setUp"})
 * @Revs(10)
 * @Iterations(5)
 */
final class RenderPageBench
{
    private MiDy $app;

    private ServerRequestInterface $carveRequest;

    private ServerRequestInterface $markdownRequest;

    public function setUp(): void
    {
        $_SERVER['ENABLE_CACHE'] = 'false';
        $fixtures = __DIR__ . '/fixtures';
        $cache = sys_get_temp_dir() . '/midy-carve-bench-cache-' . getmypid();

        $this->app = new class (
            appRoot: dirname(__DIR__),
            routesPath: $fixtures . '/routes',
            templatesPath: $fixtures . '/templates',
            cachePath: $cache . '/cache',
            configPath: $cache . '/config',
            publicPath: $cache . '/public',
            baseUrl: 'http://localhost/',
        ) extends MiDy {
            protected function extendContainer(ContainerBuilder $containerBuilder): void
            {
                CarveSupport::register($containerBuilder);
            }
        };

        $factory = new Psr17Factory();
        $this->carveRequest = $factory->createServerRequest('GET', 'http://localhost/page.crv');
        $this->markdownRequest = $factory->createServerRequest('GET', 'http://localhost/page.md');
        $this->app->handle($this->carveRequest);
        $this->app->handle($this->markdownRequest);
    }

    public function benchCarvePage(): void
    {
        $response = $this->app->handle($this->carveRequest);
        if ($response->getStatusCode() !== 200 || !str_contains((string)$response->getBody(), 'A page of ordinary words')) {
            throw new \RuntimeException('Carve page request failed: ' . $response->getStatusCode() . ' ' . (string)$response->getBody());
        }
    }

    public function benchMarkdownPage(): void
    {
        $response = $this->app->handle($this->markdownRequest);
        if ($response->getStatusCode() !== 200 || !str_contains((string)$response->getBody(), 'A page of ordinary words')) {
            throw new \RuntimeException('Markdown page request failed: ' . $response->getStatusCode() . ' ' . (string)$response->getBody());
        }
    }
}
