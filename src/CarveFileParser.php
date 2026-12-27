<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\MiDy\PageTree\LogicalPath;
use Crell\MiDy\PageTree\ParsedFrontmatter;
use Crell\MiDy\PageTree\Parser\FileParser;
use Crell\MiDy\PageTree\Parser\FileParserError;
use Psr\Log\LoggerInterface;
use SplFileInfo;

class CarveFileParser implements FileParser
{
    /**
     * The `other` key that marks an indexed file CarveLatteHandler must not serve.
     */
    public const string INVALID = 'midy-carve:invalid';

    public private(set) array $supportedExtensions = ['crv'];

    public function __construct(
        private readonly CarvePageLoader $loader,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function map(SplFileInfo $fileInfo, LogicalPath $parentLogicalPath, string $basename): ParsedFrontmatter|FileParserError
    {
        try {
            $document = $this->loader->load($fileInfo->getPathname());
        } catch (InvalidFrontmatter $e) {
            $this->logger?->error($e->getMessage(), ['file' => $fileInfo->getPathname(), 'exception' => $e]);

            // A record keeps the siblings working and lets MiDy see the corrected file; a rejected file is never read again.
            return new CarvePage(hidden: true, routable: false, other: [self::INVALID => true]);
        }

        return $document !== null ? $document->page : FileParserError::FileNotSupported;
    }
}
