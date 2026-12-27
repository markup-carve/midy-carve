<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use Crell\MiDy\MiDy;
use DI\ContainerBuilder;
use MarkupCarve\Carve\Options;
use MarkupCarve\MiDy\CarveSupport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Serves one temporary .crv page at /page through a real MiDy app.
 */
final class PageSite
{
    public static function body(string $source, ?Options $options = null): string
    {
        $tmp = sys_get_temp_dir() . '/midy-carve-page-' . getmypid();
        $files = new Filesystem();
        $files->dumpFile("$tmp/routes/page.crv", $source);

        try {
            $app = new class ($tmp, $options) extends MiDy {
                public function __construct(string $tmp, private readonly ?Options $options)
                {
                    parent::__construct(
                        appRoot: dirname(__DIR__),
                        routesPath: "$tmp/routes",
                        templatesPath: __DIR__ . '/fixtures/site/templates',
                        cachePath: "$tmp/cache",
                        configPath: "$tmp/configuration",
                        publicPath: "$tmp/public",
                        baseUrl: 'http://localhost/',
                    );
                }

                /**
                 * @param \DI\ContainerBuilder<\DI\Container> $containerBuilder
                 */
                protected function extendContainer(ContainerBuilder $containerBuilder): void
                {
                    CarveSupport::register($containerBuilder, $this->options);
                }
            };

            return (string)$app->handle(new Psr17Factory()->createServerRequest('GET', 'http://localhost/page'))->getBody();
        } finally {
            $files->remove($tmp);
        }
    }
}
