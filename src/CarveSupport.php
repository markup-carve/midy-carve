<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\MiDy\PageTree\Parser\MultiplexedFileParser;
use Crell\MiDy\PageTree\Router\PageTreeRouter;
use DI\ContainerBuilder;
use Latte\Engine;
use Psr\Container\ContainerInterface;

use function DI\autowire;
use function DI\decorate;

/**
 * Adds .crv pages and the `|carve` filter to a MiDy app; call it from `extendContainer()`.
 */
final class CarveSupport
{
    /**
     * @param ContainerBuilder<\DI\Container> $builder
     * @param array<string, mixed> $renderOptions carve-php render options for pages and the filter
     */
    public static function register(ContainerBuilder $builder, array $renderOptions = []): void
    {
        $builder->addDefinitions([
            CarvePageLoader::class => autowire(),
            CarveFileParser::class => autowire(),
            CarveLatteHandler::class => autowire()->constructorParameter('renderOptions', $renderOptions),
            CarveLatteExtension::class => autowire()->constructorParameter('renderOptions', $renderOptions),
            MultiplexedFileParser::class => decorate(static function (MultiplexedFileParser $parser, ContainerInterface $c) {
                $parser->addParser($c->get(CarveFileParser::class));
                return $parser;
            }),
            PageTreeRouter::class => decorate(static function (PageTreeRouter $router, ContainerInterface $c) {
                $router->addHandler($c->get(CarveLatteHandler::class));
                return $router;
            }),
            Engine::class => decorate(static function (Engine $engine, ContainerInterface $c) {
                $engine->addExtension($c->get(CarveLatteExtension::class));
                return $engine;
            }),
        ]);
    }
}
