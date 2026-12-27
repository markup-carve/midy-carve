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
            // MiDy indexes a whole folder in one request, so one bad file must not stop its siblings.
            $this->logger?->error($e->getMessage(), ['file' => $fileInfo->getPathname(), 'exception' => $e]);

            return FileParserError::FileNotSupported;
        }

        return $document !== null ? $document->page : FileParserError::FileNotSupported;
    }
}
