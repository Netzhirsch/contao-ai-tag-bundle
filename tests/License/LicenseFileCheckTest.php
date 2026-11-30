<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Tests\License;

use Doctrine\DBAL\Connection;
use Netzhirsch\ContaoAiTagBundle\License\LicenseFileCheck;
use Netzhirsch\ContaoAiTagBundle\License\LicenseGate;
use Netzhirsch\ContaoAiTagBundle\License\LicenseStore;
use Netzhirsch\ContaoAiTagBundle\License\LicenseToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class LicenseFileCheckTest extends TestCase
{
    private string $projectDir;

    private string $publicKey;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/ai-tag-file-check-'.bin2hex(random_bytes(6));
        mkdir($this->projectDir, 0o777, true);

        $this->publicKey = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * Der Fall eines geleerten var/ oder eines zweiten App-Servers: markiert ist
     * etwas, ein Besitznachweis liegt hier aber nicht.
     */
    public function testReportsMarkedFilesWithoutProofOfOwnership(): void
    {
        $this->assertSame(3, $this->check($this->publicKey, new LicenseStore($this->projectDir), 3)->markedWithoutLicence());
    }

    /**
     * Das Gate legt die Datei bei jeder Pruefung fuer die High-Water-Mark an. Eine
     * vorhandene Datei ohne Besitznachweis ist deshalb trotzdem eine verlorene.
     */
    public function testAFileHoldingOnlyTheHighWaterMarkStillCountsAsLost(): void
    {
        $store = new LicenseStore($this->projectDir);
        $store->bumpHwm(time() + 7200);

        $this->assertFileExists($store->filePath());
        $this->assertSame(3, $this->check($this->publicKey, $store, 3)->markedWithoutLicence());
    }

    /**
     * Eine abgelaufene oder widerrufene Lizenz mit Besitznachweis ist kein Verlust -
     * dort hilft "Lizenz aktualisieren", und das sagt die Seite ohnehin.
     */
    public function testStaysQuietWhenTheInstallationWasBoundHere(): void
    {
        $store = new LicenseStore($this->projectDir);
        $store->setInstanceSecret('geheim');

        $this->assertSame(0, $this->check($this->publicKey, $store, 3)->markedWithoutLicence());
    }

    public function testStaysQuietWithoutMarkedFiles(): void
    {
        $this->assertSame(0, $this->check($this->publicKey, new LicenseStore($this->projectDir), 0)->markedWithoutLicence());
    }

    public function testStaysQuietWithoutEnforcement(): void
    {
        $this->assertSame(0, $this->check('', new LicenseStore($this->projectDir), 3)->markedWithoutLicence());
    }

    private function check(string $publicKey, LicenseStore $store, int $marked): LicenseFileCheck
    {
        $connection = $this->createStub(Connection::class);
        $connection
            ->method('fetchOne')
            ->willReturn((string) $marked)
        ;

        $requestStack = new RequestStack();
        $requestStack->push(Request::create('https://kunde.de/'));

        return new LicenseFileCheck(new LicenseGate(new LicenseToken($publicKey), $store, $requestStack), $store, $connection);
    }
}
