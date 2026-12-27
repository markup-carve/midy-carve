<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use MarkupCarve\Carve\Options;
use MarkupCarve\MiDy\CarvePageLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SummaryRegionTest extends TestCase
{
    /**
     * @return array<string, array{string, string|null}>
     */
    public static function regions(): array
    {
        return [
            'list' => ["- One\n- Two\n  1. Three\n  2. Four", 'One Two Three Four'],
            'table' => ["|= a |= b |\n| c | d |", 'a b c d'],
            'code block' => ["```\nhello\n```", 'hello'],
            'zero' => ['0', '0'],
            'inline content' => ["> A [link](https://example.com), `code` and *bold*.\n\nx^[note]", 'A link, code and bold. x'],
            'typography and symbol' => ['A -- B :heart:', 'A -- B ♥'],
            'captioned image' => ["![Alt](a.png)\n^ Caption", 'Alt'],
            'symbol in a caption' => ["![Alt](a.png)\n^ :heart:", 'Alt'],
            'nothing visible' => ['%% comment', null],
        ];
    }

    #[DataProvider('regions')]
    public function testRegionText(string $region, ?string $summary): void
    {
        $this->assertSame($summary, $this->summary("%% #region summary\n$region\n%% #endregion\n"));
    }

    public function testMarkersMayHoldMoreWhitespace(): void
    {
        $this->assertSame('Hello', $this->summary("%% #region  summary\nHello\n%% #endregion"));
        $this->assertSame('Olá', $this->summary("%%#region\tsummary\r\nOlá\r\n%%#endregion"));
    }

    private function summary(string $source): ?string
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'midy-carve');
        try {
            file_put_contents($file, $source);
            $options = new Options(smartTypography: false, symbols: ['heart' => '♥']);

            return new CarvePageLoader(renderOptions: $options)->load($file)?->page->summary;
        } finally {
            unlink($file);
        }
    }
}
