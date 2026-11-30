<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\License;

use Symfony\Component\Filesystem\Path;

/**
 * Haelt Token und Betriebsdaten der Lizenz in `license.json`, standardmaessig
 * unter `var/netzhirsch-ai-tag/`.
 *
 *   token string das aktuelle signierte Token ('' = keines)
 *   instance_secret string beweist dem Server, dass DIESE Installation die Lizenz
 *                           besitzt (wird genau einmal ausgegeben, bei der Bindung)
 *   plan string letzter gemeldeter Plan (nur zur Anzeige)
 *   hwm int hoechster je gesehener Zeitstempel (Schutz gegen
 *                           Zurueckstellen der Uhr), nur vorwaerts
 *   last_renew_at int Zeitpunkt des letzten Erneuerungsversuchs (Drosselung)
 *   latest_version string vom Server angekuendigte Fassung ('' = keine)
 *   release_notes_url string Adresse der Release Notes dazu ('' = keine)
 *   security_release bool ob diese Ankuendigung sicherheitsrelevant ist
 *
 * Die Datei liegt unter var/ und ist damit kein Konfigurationsgegenstand: sie
 * rotiert, wird von Cron und Backend geschrieben und nicht von Hand gepflegt.
 * Weder Token noch instance_secret gehen jemals ins Protokoll oder ins Backend.
 *
 * Mehrere App-Server hinter einem Load Balancer haben jeder ihr eigenes var/.
 * Dort kennzeichnete nur der Server, auf dem die Lizenz aktiviert worden war; auf
 * allen anderen blieben die Bilder je nach Zufall der Verteilung
 * ungekennzeichnet. Deshalb laesst sich das Verzeichnis ueber license_storage_dir
 * auf gemeinsamen Speicher legen.
 */
final class LicenseStore
{
    /**
     * Mindest-Vorsprung, ab dem die High-Water-Mark neu geschrieben wird (Sekunden).
     */
    private const HWM_WRITE_GRANULARITY = 3600;

    public function __construct(
        private readonly string $projectDir,
        /**
         * Verzeichnis der Lizenzdatei, absolut oder relativ zum Projektverzeichnis
         * ('' = var/netzhirsch-ai-tag).
         */
        private readonly string $storageDir = '',
    ) {
    }

    public function getToken(): string
    {
        return (string) ($this->load()['token'] ?? '');
    }

    public function setToken(string $token): bool
    {
        $data = $this->load();
        $data['token'] = trim($token);

        return $this->write($data);
    }

    /**
     * Das Geheimnis, das diese Installation als Inhaberin der Lizenz ausweist. Der
     * Server gibt es bei der Bindung genau einmal heraus; danach geht es bei jedem
     * Aufruf mit. Leer bis zur Erstaktivierung.
     */
    public function getInstanceSecret(): string
    {
        return (string) ($this->load()['instance_secret'] ?? '');
    }

    public function setInstanceSecret(string $secret): bool
    {
        $secret = trim($secret);

        if ('' === $secret) {
            return false;
        }

        $data = $this->load();
        $data['instance_secret'] = $secret;

        return $this->write($data);
    }

    /**
     * Der vom Server gemeldete Plan ('monthly', 'annual', 'internal', 'staging' oder
     * '' bei unbekannt). Reine Anzeige - entschieden wird allein anhand des Tokens.
     */
    public function getPlan(): string
    {
        return (string) ($this->load()['plan'] ?? '');
    }

    public function setPlan(string $plan): bool
    {
        $data = $this->load();
        $data['plan'] = trim($plan);

        return $this->write($data);
    }

    /**
     * Die vom Lizenzserver angekuendigte Fassung ('' = keine Ankuendigung). Reine
     * Anzeige: sie beruehrt weder das Gate noch das Token. Netzhirsch pflegt sie von
     * Hand, eine getaggte Version ist also nicht automatisch eine angekuendigte.
     */
    public function getLatestVersion(): string
    {
        return (string) ($this->load()['latest_version'] ?? '');
    }

    /**
     * Adresse der Release Notes zur angekuendigten Fassung ('' = keine). Schon beim
     * Speichern auf https geprueft, siehe setUpdateNotice().
     */
    public function getReleaseNotesUrl(): string
    {
        return (string) ($this->load()['release_notes_url'] ?? '');
    }

    /**
     * Ob die angekuendigte Fassung sicherheitsrelevant ist. Dieses Signal transportiert die
     * Composer-Metadatei nicht, es kann nur vom Lizenzserver kommen.
     */
    public function isSecurityRelease(): bool
    {
        return (bool) ($this->load()['security_release'] ?? false);
    }

    /**
     * Uebernimmt die Ankuendigung aus einer Serverantwort - ausdruecklich auch die
     * leere, damit ein zurueckgezogener Hinweis wieder verschwindet.
     *
     * Geprueft wird hier und nicht in der Vorlage: die Werte kommen zwar vom eigenen
     * Server, aber was hier hereinkommt, landet spaeter im Backend-Markup. Was nicht wie
     * eine Version aussieht oder nicht https ist, wird verworfen statt gespeichert.
     */
    public function setUpdateNotice(string $latestVersion, string $releaseNotesUrl, bool $securityRelease): bool
    {
        $version = trim($latestVersion);

        if (!preg_match('/^[A-Za-z0-9._+-]{1,32}$/', $version)) {
            $version = '';
        }

        $url = trim($releaseNotesUrl);

        // Ohne angekuendigte Fassung gibt es auch nichts zu verlinken.
        if ('' === $version || !str_starts_with($url, 'https://')) {
            $url = '';
        }

        $data = $this->load();
        $data['latest_version'] = $version;
        $data['release_notes_url'] = $url;
        $data['security_release'] = '' !== $version && $securityRelease;

        return $this->write($data);
    }

    public function getHwm(): int
    {
        return (int) ($this->load()['hwm'] ?? 0);
    }

    /**
     * Setzt die High-Water-Mark hoch. Sie laeuft nur vorwaerts, damit ein
     * zurueckgestellter Systemzeitpunkt ein abgelaufenes Token nicht wieder gueltig
     * macht. Bestmoeglich, kein harter Schutz: die Datei liegt beim Kunden.
     *
     * Geschrieben wird nur bei einem nennenswerten Sprung. Das Gate ruft die Methode
     * bei jedem Bild auf; sekundenweise Schreibvorgaenge waeren sinnlose Last, und
     * jedes Lesen-Aendern-Schreiben ist ein Fenster, in dem ein parallel erneuertes
     * Token verloren gehen koennte. Eine Stunde Genauigkeit genuegt hier voellig.
     */
    public function bumpHwm(int $timestamp): void
    {
        $data = $this->load();

        if ($timestamp > (int) ($data['hwm'] ?? 0) + self::HWM_WRITE_GRANULARITY) {
            $data['hwm'] = $timestamp;
            $this->write($data);
        }
    }

    public function getLastRenewAt(): int
    {
        return (int) ($this->load()['last_renew_at'] ?? 0);
    }

    public function setLastRenewAt(int $timestamp): void
    {
        $data = $this->load();
        $data['last_renew_at'] = $timestamp;
        $this->write($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function load(): array
    {
        $path = $this->filePath();

        if (!is_file($path)) {
            return [];
        }

        $raw = $this->readLocked($path);

        if (null === $raw) {
            return [];
        }

        $decoded = json_decode($raw, true);

        return \is_array($decoded) ? $decoded : [];
    }

    public function filePath(): string
    {
        return $this->directory().\DIRECTORY_SEPARATOR.'license.json';
    }

    private function directory(): string
    {
        $configured = trim($this->storageDir);

        if ('' === $configured) {
            return $this->projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'netzhirsch-ai-tag';
        }

        return Path::makeAbsolute($configured, $this->projectDir);
    }

    /**
     * Liest mit geteilter Sperre. Geschrieben wird mit LOCK_EX, und file_put_contents
     * kuerzt die Datei erst, nachdem es die Sperre hat. Ohne Sperre beim Lesen
     * koennte ein Bildaufruf genau dazwischen eine leere Datei sehen, "no_token"
     * schliessen und das Bild ungekennzeichnet erzeugen - auf gemeinsamem Speicher
     * mit mehreren schreibenden Servern ist das Fenster groesser als auf einem.
     */
    private function readLocked(string $path): string|null
    {
        $handle = @fopen($path, 'r');

        if (false === $handle) {
            return null;
        }

        try {
            // Ohne Sperre (etwa auf einem Dateisystem, das keine kennt) trotzdem lesen: ein
            // seltener Teilstand ist besser als gar keine Lizenz.
            @flock($handle, LOCK_SH);
            $raw = stream_get_contents($handle);

            return false === $raw ? null : $raw;
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function write(array $data): bool
    {
        $directory = \dirname($this->filePath());

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return false;
        }

        return false !== @file_put_contents(
            $this->filePath(),
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
            LOCK_EX,
        );
    }
}
