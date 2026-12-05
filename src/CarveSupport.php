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
     * @param \DI\ContainerBuilder<\DI\Container> $builder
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
                $parser->addParser(self::service($c, CarveFileParser::class));

                return $parser;
            }),
            PageTreeRouter::class => decorate(static function (PageTreeRouter $router, ContainerInterface $c) {
                $router->addHandler(self::service($c, CarveLatteHandler::class));

                return $router;
            }),
            Engine::class => decorate(static function (Engine $engine, ContainerInterface $c) {
                $engine->addExtension(self::service($c, CarveLatteExtension::class));

                return $engine;
            }),
        ]);
    }

    /**
     * @template T of object
     *
     * @param \Psr\Container\ContainerInterface $c
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(ContainerInterface $c, string $class): object
    {
        $service = $c->get($class);
        assert($service instanceof $class);

        return $service;
    }
}
