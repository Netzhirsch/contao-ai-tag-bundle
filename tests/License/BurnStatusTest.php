<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Tests\License;

use Contao\Image\Metadata\MetadataReaderWriter;
use Imagine\Image\ImagineInterface;
use Netzhirsch\ContaoAiTagBundle\Image\FontLocator;
use Netzhirsch\ContaoAiTagBundle\Image\TagRenderer;
use Netzhirsch\ContaoAiTagBundle\Image\TagStyle;
use Netzhirsch\ContaoAiTagBundle\License\BurnStatus;
use Netzhirsch\ContaoAiTagBundle\License\LicenseGate;
use Netzhirsch\ContaoAiTagBundle\License\LicenseStore;
use Netzhirsch\ContaoAiTagBundle\License\LicenseToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class BurnStatusTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/ai-tag-burn-'.bin2hex(random_bytes(6));
        mkdir($this->projectDir, 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testBurnsWithLicenceAndFont(): void
    {
        $status = (new BurnStatus($this->gate(''), $this->renderer()))->describe();

        $this->assertTrue($status['active']);
        $this->assertSame(BurnStatus::REASON_OK, $status['reason']);
        $this->assertSame('not_enforced', $status['license_reason']);
        $this->assertSame(BurnStatus::serverName(), $status['server']);
    }

    /**
     * Der Fall eines zweiten App-Servers ohne eigene Lizenzdatei: markiert ist die
     * Datei fuer alle, eingebrannt wird hier aber nicht.
     */
    public function testNamesTheLicenceReasonWhenNothingIsBurnt(): void
    {
        $keypair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));

        $status = (new BurnStatus($this->gate($publicKey), $this->renderer()))->describe();

        $this->assertFalse($status['active']);
        $this->assertSame(BurnStatus::REASON_LICENSE, $status['reason']);
        $this->assertSame('no_token', $status['license_reason']);
        $this->assertNull($status['license_expires_at']);
    }

    public function testWithoutAFontNothingIsBurntEitherWay(): void
    {
        $renderer = $this->renderer(new FontLocator(null, $this->projectDir.'/fehlt.ttf'));

        $status = (new BurnStatus($this->gate(''), $renderer))->describe();

        $this->assertFalse($status['active']);
        $this->assertSame(BurnStatus::REASON_NO_FONT, $status['reason']);
    }

    /**
     * Die Antwort geht per MCP an Benutzer der Dateiverwaltung - nichts darin darf
     * Token, Besitznachweis oder Pfade preisgeben.
     */
    public function testRevealsNoSecretsOrPaths(): void
    {
        $store = new LicenseStore($this->projectDir);
        $store->setToken('payload.signature');
        $store->setInstanceSecret('geheim');

        $status = (new BurnStatus($this->gate('', $store), $this->renderer()))->describe();
        $encoded = (string) json_encode($status);

        $this->assertSame(['active', 'reason', 'license_reason', 'license_expires_at', 'license_in_grace', 'server'], array_keys($status));
        $this->assertStringNotContainsString('payload.signature', $encoded);
        $this->assertStringNotContainsString('geheim', $encoded);
    }

    private function gate(string $publicKey, LicenseStore|null $store = null): LicenseGate
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('https://kunde.de/'));

        return new LicenseGate(new LicenseToken($publicKey), $store ?? new LicenseStore($this->projectDir), $requestStack);
    }

    private function renderer(FontLocator|null $fontLocator = null): TagRenderer
    {
        return new TagRenderer(
            $this->createStub(ImagineInterface::class),
            $this->createStub(MetadataReaderWriter::class),
            $fontLocator ?? new FontLocator(),
            new Filesystem(),
            new TagStyle(),
        );
    }
}
