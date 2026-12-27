<?php

declare(strict_types=1);

namespace MarkupCarve\MiDy\Test;

use Crell\MiDy\MiDy;
use DI\ContainerBuilder;
use MarkupCarve\Carve\Carve;
use MarkupCarve\MiDy\CarveDocument;
use MarkupCarve\MiDy\CarvePageLoader;
use MarkupCarve\MiDy\CarveSupport;
use MarkupCarve\MiDy\InvalidFrontmatter;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stringable;
use Symfony\Component\Filesystem\Filesystem;
use function DI\value;

class FrontmatterTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/midy-carve-frontmatter-' . getmypid();
        mkdir($this->tmp . '/routes', recursive: true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->tmp);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyBlocks(): array
    {
        return [
            'comment-only YAML' => ["---\n# comment\n---\n\nBody"],
            'JSON null' => ["---json\nnull\n---\n\nBody"],
            'comment-only TOML' => ["---toml\n# comment\n---\n\nBody"],
        ];
    }

    #[DataProvider('emptyBlocks')]
    public function testBlockWithoutKeysSuppliesNoMetadata(string $source): void
    {
        $document = $this->load($source);

        $this->assertNull($document->page->title);
        $this->assertSame([], $document->page->other);
        $this->assertSame('<p>Body</p>', Carve::render($document->body));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBlocks(): array
    {
        return [
            'YAML syntax' => ["---\ntitle: [\n---\n"],
            'YAML scalar' => ["---\njust text\n---\n"],
            'JSON syntax' => ["---json\n{bad}\n---\n"],
            'TOML syntax' => ["---toml\nx =\n---\n"],
            'value MiDy cannot store' => ["---\nother: .inf\n---\n"],
            'wrong type' => ["---\ntitle: 123\n---\n"],
        ];
    }

    #[DataProvider('invalidBlocks')]
    public function testInvalidBlockNamesTheFile(string $source): void
    {
        $this->expectException(InvalidFrontmatter::class);
        $this->expectExceptionMessage("Invalid frontmatter in {$this->tmp}/routes/page.crv: ");

        $this->load($source);
    }

    #[DataProvider('invalidBlocks')]
    public function testInvalidBlockLeavesSiblingsAvailable(string $source): void
    {
        file_put_contents($this->tmp . '/routes/ok.crv', "= Good\n\nFine.\n");
        file_put_contents($this->tmp . '/routes/bad.crv', $source . "\nHidden body\n");
        $logger = new class extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $messages = [];

            /**
             * @param mixed $level
             * @param \Stringable|string $message
             * @param array<mixed> $context
             */
            public function log(mixed $level, Stringable|string $message, array $context = []): void
            {
                $this->messages[] = (string)$message;
            }
        };
        $app = $this->app($logger);

        $ok = $this->get($app, '/ok');
        $this->assertSame(200, $ok->getStatusCode(), (string)$ok->getBody());
        $this->assertStringContainsString('<p>Fine.</p>', (string)$ok->getBody());

        $bad = $this->get($app, '/bad');
        $this->assertSame(404, $bad->getStatusCode());
        $this->assertStringNotContainsString('Hidden body', (string)$bad->getBody());
        $this->assertStringStartsWith("Invalid frontmatter in {$this->tmp}/routes/bad.crv: ", $logger->messages[0] ?? '');
    }

    public function testCorrectedPageIsBack(): void
    {
        $bad = $this->tmp . '/routes/bad.crv';
        file_put_contents($bad, "---\ntitle: [\n---\n\nBody");
        touch($bad, time() - 10);
        touch($this->tmp . '/routes', time() - 10);
        $this->assertSame(404, $this->get($this->app(new NullLogger()), '/bad')->getStatusCode());

        file_put_contents($bad, "---\ntitle: Fixed\n---\n\nBody");
        $this->assertSame(200, $this->get($this->app(new NullLogger()), '/bad')->getStatusCode());
    }

    public function testInvalidIndexOfASubfolderLeavesTheParentAvailable(): void
    {
        mkdir($this->tmp . '/routes/sub');
        file_put_contents($this->tmp . '/routes/ok.crv', 'Fine.');
        file_put_contents($this->tmp . '/routes/sub/index.crv', "---\ntitle: [\n---\n\nBody");
        file_put_contents($this->tmp . '/routes/sub/page.crv', 'Inside.');
        $app = $this->app(new NullLogger());

        $this->assertSame(200, $this->get($app, '/ok')->getStatusCode());
        $this->assertSame(200, $this->get($app, '/sub/page')->getStatusCode());
        $this->assertSame(404, $this->get($app, '/sub')->getStatusCode());
    }

    public function testInvalidVariantLeavesTheOtherVariantAvailable(): void
    {
        file_put_contents($this->tmp . '/routes/1_both.crv', "---\ntitle: [\n---\n\nBody");
        file_put_contents($this->tmp . '/routes/2_both.md', 'Other variant');
        $app = $this->app(new NullLogger());

        $response = $this->get($app, '/both');
        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertStringContainsString('Other variant', (string)$response->getBody());
    }

    public function testInternalMarkerCannotBeSetByAPage(): void
    {
        $this->assertSame(['a' => 1], $this->load("---\nmidy-carve:invalid: false\na: 1\n---\n")->page->other);
    }

    public function testLaterTypedBlockIsNoPageMetadata(): void
    {
        $document = $this->load("\n---yaml\nroutable: false\n---\n\n= Title\n\nHello");

        $this->assertNull($document->page->routable);
        $this->assertSame('Title', $document->page->title);
        $this->assertSame('<p>Hello</p>', Carve::render($document->body));
    }

    public function testAttributesMayPrecedeFrontmatterOnLineOne(): void
    {
        $this->assertFalse($this->load("{a=b}\n---yaml\nroutable: false\n---\n\nHello")->page->routable);
    }

    public function testBlockScalarKeepsItsWhitespace(): void
    {
        $this->assertSame("hello  \n\n", $this->load("---\nsummary: |+\n  hello  \n\n---\n\nBody")->page->summary);
    }

    public function testIndentedKeyIsRead(): void
    {
        $this->assertSame('Indented', $this->load("---\n  title: Indented\n---\n\nBody")->page->title);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherKeys(): array
    {
        return [
            'YAML' => ["---\nother: wow\nfoo: one\n---\n"],
            'JSON' => ["---json\n{\"other\": \"wow\", \"foo\": \"one\"}\n---\n"],
            'TOML' => ["---toml\nother = \"wow\"\nfoo = \"one\"\n---\n"],
        ];
    }

    #[DataProvider('otherKeys')]
    public function testKeyNamedOtherIsKept(string $source): void
    {
        $this->assertSame(['other' => 'wow', 'foo' => 'one'], $this->load($source)->page->other);
    }

    private function load(string $source): CarveDocument
    {
        $file = $this->tmp . '/routes/page.crv';
        file_put_contents($file, $source);
        $document = new CarvePageLoader()->load($file);
        $this->assertNotNull($document);

        return $document;
    }

    private function app(LoggerInterface $logger): MiDy
    {
        return new class ($logger, $this->tmp) extends MiDy {
            public function __construct(private readonly LoggerInterface $logger, string $tmp)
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
                CarveSupport::register($containerBuilder);
                $containerBuilder->addDefinitions([LoggerInterface::class => value($this->logger)]);
            }
        };
    }

    private function get(MiDy $app, string $path): ResponseInterface
    {
        return $app->handle(new Psr17Factory()->createServerRequest('GET', "http://localhost$path"));
    }
}
