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
     * @param array<string, mixed> $renderOptions carve-php render options, such as `headingShift` or `extensions`
     */
    public function __construct(
        private readonly ResponseBuilder $builder,
        private readonly ResponseCacher $cacher,
        private readonly CarvePageLoader $loader,
        private readonly LatteThemeExtension $themeExtension,
        private readonly TemplateRenderer $renderer,
        private readonly MarkdownLatteConfiguration $config,
        private readonly array $renderOptions = [],
    ) {}

    public function handle(ServerRequestInterface $request, Page $page, string $ext): ?RouteResult
    {
        return new RouteSuccess(
            action: $this->action(...),
            arguments: [
                'file' => $page->variant($ext)->physicalPath,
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
     * @param array<string, string|int|float> $query
     */
    public function action(ServerRequestInterface $request, Page $page, PhysicalPath $file, array $query): ResponseInterface
    {
        return $this->cacher->handleCacheableFileRequest($request, (string)$file, function () use ($file, $page, $query) {
            $document = $this->loader->load((string)$file);
            if ($document === null) {
                return $this->builder->notFound('');
            }

            $template = $this->themeExtension->findTemplatePath($page->other['template'] ?? $this->config->defaultPageTemplate);

            $result = $this->renderer->render($template, [
                'currentPage' => $page,
                'query' => new HttpQuery($query),
                'content' => new Html(Carve::render($document->body, $this->renderOptions)),
            ]);

            return $this->builder->ok($result->content, $result->contentType);
        });
    }
}
