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
        $root = dirname(__DIR__) . '/_bench-run-' . getmypid();
        $routes = $root . '/routes';
        $templates = $root . '/templates';
        if (!is_dir($routes)) {
            mkdir($routes, recursive: true);
        }
        if (!is_dir($templates)) {
            mkdir($templates, recursive: true);
        }

        $sentence = 'A page of ordinary words lets both parsers do representative work while the template stays the same.';
        $words = explode(' ', str_repeat($sentence . ' ', 6));
        $paragraph = implode(' ', array_slice($words, 0, 100));
        $body = str_repeat($paragraph . "\n\n", 20);
        file_put_contents($routes . '/page.crv', "# Bench page\n\n" . $body);
        file_put_contents($routes . '/page.md', "# Bench page\n\n" . $body);
        file_put_contents($templates . '/layout.latte', "{contentType text/html}\n<main>{block content}{/block}</main>\n");

        $this->app = new class (
            appRoot: dirname(__DIR__),
            routesPath: $routes,
            templatesPath: $templates,
            cachePath: $root . '/cache',
            configPath: $root . '/config',
            publicPath: $root . '/public',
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
