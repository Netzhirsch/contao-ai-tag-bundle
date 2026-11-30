<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Tests\Mcp;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\Image\Metadata\MetadataReaderWriter;
use Doctrine\DBAL\Connection;
use Imagine\Image\ImagineInterface;
use Netzhirsch\ContaoAiTagBundle\Audit\AiTagAuditLogger;
use Netzhirsch\ContaoAiTagBundle\Image\AiTagResolver;
use Netzhirsch\ContaoAiTagBundle\Image\CornerSelector;
use Netzhirsch\ContaoAiTagBundle\Image\FontLocator;
use Netzhirsch\ContaoAiTagBundle\Image\TagRenderer;
use Netzhirsch\ContaoAiTagBundle\Image\TagStyle;
use Netzhirsch\ContaoAiTagBundle\License\BurnStatus;
use Netzhirsch\ContaoAiTagBundle\License\LicenseGate;
use Netzhirsch\ContaoAiTagBundle\License\LicenseStore;
use Netzhirsch\ContaoAiTagBundle\License\LicenseToken;
use Netzhirsch\ContaoAiTagBundle\Mcp\AiTagTool;
use Netzhirsch\ContaoMcpBundle\Server\ExtensionToolRegistrar;
use PhpMcp\Server\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Eingabepruefung laeuft absichtlich vor jedem Datenbank- und Rechtezugriff -
 * deshalb sind diese Faelle ohne verdrahtete MCP-Dienste pruefbar.
 */
#[Group('mcp')]
class AiTagToolTest extends TestCase
{
    private string|null $licenceDir = null;

    protected function tearDown(): void
    {
        if (null !== $this->licenceDir) {
            (new Filesystem())->remove($this->licenceDir);
        }
    }

    #[DataProvider('invalidPathProvider')]
    public function testRejectsUnsafePaths(string $path, string $expectedError): void
    {
        $result = $this->tool()->get($path);

        $this->assertSame($expectedError, $result['error'] ?? null, (string) ($result['message'] ?? ''));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPathProvider(): iterable
    {
        yield 'leer' => ['', 'invalid_path'];
        yield 'nur Leerzeichen' => ['   ', 'invalid_path'];
        yield 'absolut (unix)' => ['/etc/passwd', 'invalid_path'];
        yield 'absolut (windows)' => ['C:/windows/win.ini', 'invalid_path'];
        yield 'Rueckwaertsnavigation' => ['files/../../.env', 'invalid_path'];
        yield 'ausserhalb des Upload-Verzeichnisses' => ['var/logs/prod.log', 'invalid_path'];
        yield 'Backslashes werden normalisiert und geprueft' => ['..\\..\\secret.txt', 'invalid_path'];
    }

    public function testRejectsUnknownPosition(): void
    {
        $result = $this->tool()->set('files/demo.jpg', true, 'middle');

        $this->assertSame('invalid_input', $result['error'] ?? null);
        $this->assertStringContainsString('position must be one of', (string) $result['message']);
    }

    public function testRejectsUnknownKind(): void
    {
        $result = $this->tool()->set('files/demo.jpg', true, null, null, false, 'sideways');

        $this->assertSame('invalid_input', $result['error'] ?? null);
        $this->assertStringContainsString('kind must be one of', (string) $result['message']);
    }

    public function testRejectsOverlongText(): void
    {
        $result = $this->tool()->set('files/demo.jpg', true, null, str_repeat('a', 129));

        $this->assertSame('invalid_input', $result['error'] ?? null);
        $this->assertStringContainsString('128 characters', (string) $result['message']);
    }

    public function testRemovingTheLabelNeedsConfirmation(): void
    {
        $result = $this->tool()->set('files/demo.jpg', false);

        $this->assertSame('destructive_confirmation_required', $result['error'] ?? null);
    }

    public function testRegistersOnlyWhenTheOperatorEnabledIt(): void
    {
        $enabled = new Registry(new NullLogger());
        (new ExtensionToolRegistrar(new NullLogger()))->register($enabled, ['netzhirsch_ai_tag_get'], [AiTagTool::class]);

        $this->assertNotNull($enabled->getTool('netzhirsch_ai_tag_get'));

        $disabled = new Registry(new NullLogger());
        (new ExtensionToolRegistrar(new NullLogger()))->register($disabled, [], [AiTagTool::class]);

        $this->assertNull($disabled->getTool('netzhirsch_ai_tag_get'));
    }

    public function testEveryToolDeclaresItsPermissionRequirement(): void
    {
        $permissions = $this->tool()->getMcpToolPermissions();

        foreach (['netzhirsch_ai_tag_get', 'netzhirsch_ai_tag_list', 'netzhirsch_ai_tag_set'] as $tool) {
            $this->assertArrayHasKey($tool, $permissions, 'Ohne Deklaration waere das Werkzeug nur fuer Administratoren erreichbar.');
            $this->assertSame(['kind' => 'module', 'module' => 'files'], $permissions[$tool]);
        }
    }

    /**
     * Markiert ist eine Datei fuer alle Server, eingebrannt wird je Server. Ohne den
     * burn-Block sah eine markierte Datei auf einem unlizenzierten zweiten App-Server
     * per MCP genauso aus wie auf dem lizenzierten.
     */
    public function testGetReportsWhetherThisServerBurnsLabelsIn(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection
            ->method('fetchAssociative')
            ->willReturnOnConsecutiveCalls(
                [
                    'path' => 'files/demo.jpg',
                    'type' => 'file',
                    'netzhirschAiGenerated' => '1',
                    'netzhirschAiKind' => 'generated',
                    'netzhirschAiTagPosition' => 'auto',
                    'netzhirschAiTagText' => '',
                ],
                false,
            )
        ;

        $keypair = sodium_crypto_sign_keypair();
        $result = $this->tool($connection, base64_encode(sodium_crypto_sign_publickey($keypair)))->get('files/demo.jpg');

        $this->assertTrue($result['effective'] ?? null);
        $this->assertIsArray($result['burn'] ?? null);
        $this->assertFalse($result['burn']['active']);
        $this->assertSame('license', $result['burn']['reason']);
        $this->assertSame('no_token', $result['burn']['license_reason']);
        $this->assertArrayHasKey('server', $result['burn']);
    }

    /**
     * Die eigenen Klassen sind final - statt sie aufzuweichen, werden sie echt gebaut
     * und nur ihre Mitarbeiter attrappiert. Keiner von ihnen wird auf den hier
     * geprueften Pfaden beruehrt, ausser wo ein Test eine Verbindung mitgibt.
     */
    private function tool(Connection|null $connection = null, string $publicKey = ''): AiTagTool
    {
        $connection ??= $this->createStub(Connection::class);
        $translator = $this->createStub(TranslatorInterface::class);

        $style = new TagStyle();

        $resolver = new AiTagResolver(
            $connection,
            new RequestStack(),
            $this->createStub(PageFinder::class),
            $translator,
            new CornerSelector(),
            $style,
            '/var/www/project',
            'files',
        );

        $renderer = new TagRenderer(
            $this->createStub(ImagineInterface::class),
            $this->createStub(MetadataReaderWriter::class),
            new FontLocator(),
            new Filesystem(),
            $style,
        );

        $auditLogger = new AiTagAuditLogger(
            $connection,
            $this->createStub(Security::class),
            $translator,
        );

        // Das Gate schreibt die High-Water-Mark: deshalb ein echtes, wegraeumbares
        // Verzeichnis.
        $this->licenceDir ??= sys_get_temp_dir().'/ai-tag-mcp-'.bin2hex(random_bytes(6));
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('https://kunde.de/'));
        $gate = new LicenseGate(new LicenseToken($publicKey), new LicenseStore($this->licenceDir), $requestStack);

        return new AiTagTool(
            $connection,
            $this->createStub(ContaoFramework::class),
            $resolver,
            $renderer,
            $auditLogger,
            new BurnStatus($gate, $renderer),
            '/var/www/project',
            'files',
        );
    }
}
