<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy;

use Crell\MiDy\PageTree\LogicalPath;
use Crell\MiDy\PageTree\ParsedFrontmatter;
use Crell\MiDy\PageTree\Parser\FileParser;
use Crell\MiDy\PageTree\Parser\FileParserError;
use SplFileInfo;

class CarveFileParser implements FileParser
{
    public private(set) array $supportedExtensions = ['crv'];

    public function __construct(private readonly CarvePageLoader $loader)
    {
    }

    public function map(SplFileInfo $fileInfo, LogicalPath $parentLogicalPath, string $basename): ParsedFrontmatter|FileParserError
    {
        $document = $this->loader->load($fileInfo->getPathname());

        return $document !== null ? $document->page : FileParserError::FileNotSupported;
    }
}
