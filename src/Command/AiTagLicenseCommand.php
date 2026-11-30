<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Command;

use Netzhirsch\ContaoAiTagBundle\Image\TagRenderer;
use Netzhirsch\ContaoAiTagBundle\License\BurnStatus;
use Netzhirsch\ContaoAiTagBundle\License\LicenseFileCheck;
use Netzhirsch\ContaoAiTagBundle\License\LicenseGate;
use Netzhirsch\ContaoAiTagBundle\License\LicenseStore;
use Netzhirsch\ContaoAiTagBundle\License\RenewalClient;
use Netzhirsch\ContaoAiTagBundle\License\UpdateNotice;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lizenzzustand anzeigen und Token erneuern - fuer Betrieb und Fehlersuche
 * ohne Backend-Zugang.
 *
 * Weder Token noch instance_secret werden ausgegeben. Wer sie sehen will, kann
 * die Datei lesen; die Ausgabe eines Support-Befehls landet dagegen schnell in
 * einem Ticket oder einem Chat.
 *
 * In der CLI gibt es keinen Request-Host. Die Domain kommt dann aus
 * `license_backend_url`, sonst aus dem gespeicherten Token - siehe LicenseGate.
 */
#[AsCommand(
    name: 'netzhirsch:ai-tag:license',
    description: 'Zeigt den Lizenzzustand der KI-Kennzeichnung oder erneuert das Token.',
)]
final class AiTagLicenseCommand extends Command
{
    public function __construct(
        private readonly LicenseGate $gate,
        private readonly LicenseStore $store,
        private readonly RenewalClient $renewalClient,
        private readonly TagRenderer $renderer,
        private readonly LicenseFileCheck $fileCheck,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'status oder renew', 'status')
            ->setHelp('status zeigt den Zustand, renew erzwingt einen Erneuerungsversuch (holt auch eine interne Lizenz).')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = (string) $input->getArgument('action');

        if (!\in_array($action, ['status', 'renew'], true)) {
            $io->error(\sprintf('Unbekannte Aktion "%s". Erlaubt sind status und renew.', $action));

            return Command::INVALID;
        }

        if ('renew' === $action) {
            // Auch ein Fehlschlag ist ein Ergebnis: der Zustand danach sagt mehr als ein
            // abgebrochener Befehl, deshalb wird er in jedem Fall ausgegeben.
            $this->renew($io);
        }

        $state = $this->gate->state();

        $io->definitionList(
            ['Durchsetzung' => $state['armed'] ? 'aktiv' : 'nicht lizenzpflichtig (kein Schluessel einkompiliert)'],
            ['Kennzeichnung' => $this->burnLine($state['active'])],
            ['Grund' => $state['reason']],
            ['Art' => '' !== $state['type'] ? $state['type'] : '-'],
            ['Plan' => '' !== $state['plan'] ? $state['plan'] : '-'],
            ['Domain' => $this->domainLine($state)],
            ['Laeuft ab' => $state['expires_at'] > 0 ? date('Y-m-d H:i', $state['expires_at']).' ('.$state['days_left'].' Tage)' : '-'],
            ['Karenz' => $state['in_grace'] ? 'ja' : 'nein'],
            ['Schrift' => $this->renderer->canDraw() ? $this->renderer->fontPath() : 'KEINE gefunden - font_path setzen, sonst wird nichts eingebrannt'],
            ['Datei' => $this->store->filePath()],
            // Bei mehreren App-Servern gilt der Zustand nur fuer diesen einen.
            ['Server' => '' !== BurnStatus::serverName() ? BurnStatus::serverName() : '-'],
        );

        $marked = $this->fileCheck->markedWithoutLicence();

        if ($marked > 0) {
            $io->warning(\sprintf(
                'Auf diesem Server fehlt die Lizenzdatei, obwohl %d Dateien oder Ordner als KI markiert sind - hier wird nichts eingebrannt. War die Lizenz schon aktiviert, nicht neu aktivieren: %s vom anderen App-Server oder aus dem Backup zurueckholen; wahrscheinlich hat ein Deployment das Verzeichnis geleert. Bei mehreren App-Servern license_storage_dir auf gemeinsamen Speicher legen.',
                $marked,
                $this->store->filePath(),
            ));
        }

        $update = UpdateNotice::fromStore($this->store);

        if (null !== $update) {
            // Nur eine Notiz. Der Rueckgabewert haengt weiter allein am Lizenzzustand - ein
            // veraltetes Bundle ist kein Fehlschlag.
            $io->note(\sprintf(
                '%sVersion %s ist verfuegbar (installiert: %s).%s',
                $update['security'] ? 'Sicherheitsrelevant: ' : '',
                $update['version'],
                UpdateNotice::installedVersion(),
                '' !== $update['url'] ? ' '.$update['url'] : '',
            ));
        }

        return $state['active'] && $this->renderer->canDraw() ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * "Wird eingebrannt" gilt nur, wenn Lizenz UND Schrift da sind - sonst wuerde die
     * Zeile bei offenem Gate etwas zusichern, das ohne Schrift nicht eintritt.
     */
    private function burnLine(bool $licenseActive): string
    {
        if (!$licenseActive) {
            return 'wird NICHT eingebrannt (Lizenz)';
        }

        return $this->renderer->canDraw() ? 'wird eingebrannt' : 'wird NICHT eingebrannt (keine Schrift)';
    }

    /**
     * In der Konsole gibt es keinen Request-Host. Steht dann keine
     * license_backend_url in der Konfiguration, kommt die Domain aus dem Token selbst
     * und die Bindung ist an dieser Stelle nicht pruefbar - das muss dastehen, sonst
     * liest sich die Ausgabe wie eine bestaetigte Bindung.
     *
     * @param array{domain: string, domain_verified: bool} $state
     */
    private function domainLine(array $state): string
    {
        if ('' === $state['domain']) {
            return '-';
        }

        return $state['domain'].($state['domain_verified'] ? '' : ' (aus dem Token, nicht geprueft - license_backend_url setzen)');
    }

    private function renew(SymfonyStyle $io): void
    {
        $result = $this->renewalClient->renew(true);

        if ($result['ok'] ?? false) {
            $io->success('Token erneuert.');

            return;
        }

        $io->warning(\sprintf(
            'Erneuerung nicht moeglich: %s (%s)',
            (string) ($result['message'] ?? ''),
            (string) ($result['error'] ?? ''),
        ));
    }
}
