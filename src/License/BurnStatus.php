<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\License;

use Netzhirsch\ContaoAiTagBundle\Image\TagRenderer;

/**
 * Brennt DIESER Server gerade ein - und wenn nicht, warum nicht?
 *
 * Lizenz und Schrift sind die beiden Stellen, an denen das Einbrennen im Resizer
 * ohne Fehlermeldung unterbleibt. Ob eine Datei markiert ist, steht in der
 * Datenbank und gilt fuer alle Server; ob eingebrannt wird, entscheidet jeder
 * Server fuer sich. Bei mehreren App-Servern mit eigenem var/ war genau das die
 * Falle: markiert, auf einem Server lizenziert, auf dem anderen nicht - und das
 * Tag fehlte je nachdem, wer antwortete. Deshalb gehoert der Servername dazu.
 */
final class BurnStatus
{
    public const REASON_OK = 'ok';

    public const REASON_LICENSE = 'license';

    public const REASON_NO_FONT = 'no_font';

    public function __construct(
        private readonly LicenseGate $gate,
        private readonly TagRenderer $renderer,
    ) {
    }

    /**
     * Ohne Token, ohne instance_secret und ohne Dateipfade: das Ergebnis geht in
     * MCP-Antworten an Benutzer mit Zugriff auf die Dateiverwaltung.
     *
     * @return array{active: bool, reason: string, license_reason: string, license_expires_at: string|null, license_in_grace: bool, server: string}
     */
    public function describe(): array
    {
        $state = $this->gate->state();

        $reason = match (true) {
            !$state['active'] => self::REASON_LICENSE,
            !$this->renderer->canDraw() => self::REASON_NO_FONT,
            default => self::REASON_OK,
        };

        return [
            'active' => self::REASON_OK === $reason,
            'reason' => $reason,
            'license_reason' => $state['reason'],
            'license_expires_at' => $state['expires_at'] > 0 ? date(DATE_ATOM, $state['expires_at']) : null,
            'license_in_grace' => $state['in_grace'],
            'server' => self::serverName(),
        ];
    }

    /**
     * Der Name des Servers, auf dem dieser Prozess laeuft ('' = nicht ermittelbar).
     */
    public static function serverName(): string
    {
        $name = gethostname();

        return false === $name ? '' : $name;
    }
}
