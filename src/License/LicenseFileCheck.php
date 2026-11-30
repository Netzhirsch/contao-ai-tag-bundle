<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\License;

use Doctrine\DBAL\Connection;

/**
 * Erkennt eine verlorene Lizenzdatei: markierte Dateien in der Datenbank, aber
 * auf diesem Server kein Besitznachweis.
 *
 * Die Markierungen stehen in der Datenbank und ueberleben jedes Deployment, die
 * Lizenzdatei liegt im Dateisystem dieses Servers. Fehlt sie, hat meist ein
 * Deployment var/ geleert, oder die Seite laeuft auf mehreren App-Servern und die
 * Lizenz wurde auf einem anderen aktiviert. In beiden Faellen ist "neu
 * aktivieren" der falsche Reflex: der Server gibt den Besitznachweis nur einmal
 * heraus und meldet dann instance_mismatch. Richtig ist, die Datei zurueckzuholen
 * - das muss dastehen, bevor jemand auf Testphase oder Abonnieren klickt.
 *
 * Geprueft wird der Besitznachweis und nicht die Existenz der Datei: das Gate
 * schreibt bei jeder Pruefung die High-Water-Mark und legt die Datei dabei neu
 * an, auch ohne Token.
 */
final class LicenseFileCheck
{
    public function __construct(
        private readonly LicenseGate $gate,
        private readonly LicenseStore $store,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Anzahl der markierten Dateien und Ordner, wenn auf diesem Server der
     * Besitznachweis fehlt; sonst 0.
     */
    public function markedWithoutLicence(): int
    {
        $state = $this->gate->state();

        // Ohne Durchsetzung braucht es keine Lizenz, und eine wirksame hat ihren Nachweis.
        if (!$state['armed'] || $state['active'] || '' !== $this->store->getInstanceSecret()) {
            return 0;
        }

        try {
            return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_files WHERE netzhirschAiGenerated = '1'");
        } catch (\Throwable) {
            // Ein Hinweis, keine Bedingung: ohne Datenbank (etwa vor der Migration)
            // entfaellt er.
            return 0;
        }
    }
}
