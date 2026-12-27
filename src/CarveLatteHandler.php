<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\Carica\ExplicitActionMetadata;
use Crell\Carica\ResponseBuilder;
use Crell\Carica\Router\RouteResult;
use Crell\Carica\Router\RouteSuccess;
use Crell\MiDy\Config\MarkdownLatteConfiguration;
use Crell\MiDy\LatteTheme\LatteThemeExtension;
use Crell\MiDy\PageTree\Page;
use Crell\MiDy\PageTree\PhysicalPath;
use Crell\MiDy\PageTree\Router\HttpQuery;
use Crell\MiDy\PageTree\Router\PageHandler;
use Crell\MiDy\Services\ResponseCacher;
use Crell\MiDy\Services\TemplateRenderer;
use Latte\Runtime\Html;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\Options;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Renders a .crv page into the same page template MiDy uses for Markdown.
 */
class CarveLatteHandler implements PageHandler
{
    public private(set) array $supportedMethods = ['GET'];

    public private(set) array $supportedExtensions = ['crv'];

    /**
     * @param \Crell\Carica\ResponseBuilder $builder
     * @param \Crell\MiDy\Services\ResponseCacher $cacher
     * @param \MarkupCarve\MiDy\CarvePageLoader $loader
     * @param \Crell\MiDy\LatteTheme\LatteThemeExtension $themeExtension
     * @param \Crell\MiDy\Services\TemplateRenderer $renderer
     * @param \Crell\MiDy\Config\MarkdownLatteConfiguration $config
     * @param \MarkupCarve\Carve\Options|null $renderOptions
     */
    public function __construct(
        private readonly ResponseBuilder $builder,
        private readonly ResponseCacher $cacher,
        private readonly CarvePageLoader $loader,
        private readonly LatteThemeExtension $themeExtension,
        private readonly TemplateRenderer $renderer,
        private readonly MarkdownLatteConfiguration $config,
        private readonly ?Options $renderOptions = null,
    ) {
    }

    public function handle(ServerRequestInterface $request, Page $page, string $ext): ?RouteResult
    {
        $variant = $page->variant($ext);
        if ($variant === null || isset($variant->other[CarveFileParser::INVALID])) {
            return null;
        }

        return new RouteSuccess(
            action: $this->action(...),
            arguments: [
                'file' => $variant->physicalPath,
                'page' => $page,
                'query' => $request->getQueryParams(),
            ],
            actionDef: new ExplicitActionMetadata(
                parameterTypes: [
                    'request' => ServerRequestInterface::class,
                    'file' => PhysicalPath::class,
                    'page' => Page::class,
                    'query' => 'array',
                ],
                requestParameter: 'request',
            ),
        );
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Crell\MiDy\PageTree\Page $page
     * @param \Crell\MiDy\PageTree\PhysicalPath $file
     * @param array<string, string|int|float> $query
     */
    public function action(ServerRequestInterface $request, Page $page, PhysicalPath $file, array $query): ResponseInterface
    {
        return $this->cacher->handleCacheableFileRequest($request, (string)$file, function () use ($file, $page, $query) {
            $document = $this->loader->load((string)$file);
            if ($document === null) {
                return $this->builder->notFound('');
            }

            $template = $page->other['template'] ?? null;
            $template = $this->themeExtension->findTemplatePath(is_string($template) ? $template : $this->config->defaultPageTemplate);

            $result = $this->renderer->render($template, [
                'currentPage' => $page,
                'query' => new HttpQuery($query),
                'content' => new Html(Carve::render($document->body, $this->renderOptions)),
            ]);

            return $this->builder->ok($result->content, $result->contentType);
        });
    }
}
