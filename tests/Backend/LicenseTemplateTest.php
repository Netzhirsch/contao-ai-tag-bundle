<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Tests\Backend;

use Netzhirsch\ContaoAiTagBundle\Backend\LicenseLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Fuehrt die Backend-Vorlage der Lizenz-Seite wirklich aus.
 *
 * Anlass: die Seite brach beim ersten Aufruf auf einer echten Installation ab,
 * weil ihr eine Closure uebergeben wurde. Ein Test, der nur Klassen prueft,
 * findet so etwas nie - hier wird die Vorlage deshalb mit denselben Daten
 * gerendert, die das Modul setzt.
 *
 * Die Vorlage ist Twig, weil Contao 6 keine .html5 mehr rendert. Gerendert wird
 * mit strict_variables: ein Tippfehler in einem Variablennamen faellt so hier auf
 * und nicht erst im Backend.
 */
class LicenseTemplateTest extends TestCase
{
    private const TEMPLATE_DIR = __DIR__.'/../../contao/templates/twig';

    /**
     * @param array<string, mixed> $license
     * @param list<string>         $expected
     */
    #[DataProvider('stateProvider')]
    public function testRendersEveryState(array $license, string $plan, array $expected): void
    {
        $html = $this->render($license, $plan);

        foreach ($expected as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, list<string>}>
     */
    public static function stateProvider(): iterable
    {
        yield 'nicht lizenzpflichtig' => [
            ['armed' => false, 'active' => true, 'type' => '', 'reason' => 'not_enforced', 'domain' => 'kunde.de', 'expires_at' => 0, 'days_left' => 0, 'in_grace' => false],
            '',
            ['notice.not_enforced', 'state.not_enforced'],
        ];

        yield 'keine Lizenz' => [
            ['armed' => true, 'active' => false, 'type' => '', 'reason' => 'no_token', 'domain' => 'kunde.de', 'expires_at' => 0, 'days_left' => 0, 'in_grace' => false],
            '',
            ['action=start_trial', 'action=subscribe', 'notice.inactive', 'reason.no_token'],
        ];

        yield 'Testphase laeuft' => [
            ['armed' => true, 'active' => true, 'type' => 'trial', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 12, 'in_grace' => false],
            '',
            ['action=subscribe', 'type.trial', 'expiry.days_left'],
        ];

        yield 'bezahlt' => [
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'monthly',
            ['action=manage_billing', 'type.full'],
        ];

        yield 'interne Lizenz' => [
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'internal',
            ['type.internal', 'expiry.unlimited'],
        ];

        yield 'Karenzzeit' => [
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'expired', 'domain' => 'kunde.de', 'expires_at' => 1_700_000_000, 'days_left' => 0, 'in_grace' => true],
            'monthly',
            ['notice.grace', 'state.grace'],
        ];
    }

    /**
     * Die interne Lizenz hat keinen Stripe-Kunden - das Kundenportal darf dort nicht
     * angeboten werden, es koennte nur mit einem Fehler antworten.
     */
    public function testAnInternalLicenceOffersNoBillingButtons(): void
    {
        $html = $this->render(
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'internal',
        );

        $this->assertStringNotContainsString('action=manage_billing', $html);
        $this->assertStringNotContainsString('action=subscribe', $html);
    }

    /**
     * Ohne Durchsetzung gibt es nichts zu kaufen und nichts zu erneuern.
     */
    public function testWithoutEnforcementNoActionsAreOffered(): void
    {
        $html = $this->render(
            ['armed' => false, 'active' => true, 'type' => '', 'reason' => 'not_enforced', 'domain' => '', 'expires_at' => 0, 'days_left' => 0, 'in_grace' => false],
            '',
        );

        $this->assertStringNotContainsString('action=', $html);
    }

    /**
     * Der Hinweis auf eine neuere Fassung: sichtbar, verlinkt, und bei einem
     * sicherheitsrelevanten Release deutlicher dargestellt.
     */
    public function testShowsTheUpdateNotice(): void
    {
        $html = $this->render(
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'monthly',
            ['text' => 'Version 1.1.0 ist verfuegbar.', 'url' => 'https://example.com/notes', 'linkLabel' => 'Was sich geaendert hat', 'security' => false],
        );

        $this->assertStringContainsString('Version 1.1.0 ist verfuegbar.', $html);
        $this->assertStringContainsString('https://example.com/notes', $html);
        $this->assertStringContainsString('tl_info', $html);
    }

    public function testMarksASecurityReleaseMoreClearly(): void
    {
        $html = $this->render(
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'monthly',
            ['text' => 'Sicherheitsrelevantes Update.', 'url' => '', 'linkLabel' => 'Was sich geaendert hat', 'security' => true],
        );

        $this->assertStringContainsString('Sicherheitsrelevantes Update.', $html);
        // Ohne geprueften Verweis steht der Hinweis trotzdem, nur ohne Link.
        $this->assertStringNotContainsString('Was sich geaendert hat', $html);
        $this->assertStringContainsString('tl_error', $html);
    }

    /**
     * Der Normalfall: nichts angekuendigt, nichts zu sehen. Die Seite darf davon
     * nicht abhaengen - ein Bundle ohne diese Meldung laeuft unveraendert weiter.
     */
    public function testWithoutAnAnnouncementNothingIsShown(): void
    {
        $html = $this->render(
            ['armed' => true, 'active' => true, 'type' => 'full', 'reason' => 'ok', 'domain' => 'kunde.de', 'expires_at' => 1_800_000_000, 'days_left' => 30, 'in_grace' => false],
            'monthly',
        );

        $this->assertStringNotContainsString('update.', $html);
    }

    /**
     * Eine verlorene Lizenzdatei steht als Fehler ueber allem anderen - vor allem vor
     * der Schaltflaeche "Testphase starten", die dann der falsche Klick waere.
     */
    public function testWarnsAboutALostLicenceFile(): void
    {
        $license = ['armed' => true, 'active' => false, 'type' => '', 'reason' => 'no_token', 'domain' => 'kunde.de', 'expires_at' => 0, 'days_left' => 0, 'in_grace' => false];

        $html = $this->render($license, '', null, 'Lizenzdatei fehlt auf app-2.');

        $this->assertStringContainsString('<p class="tl_error">Lizenzdatei fehlt auf app-2.</p>', $html);
        $this->assertLessThan(strpos($html, 'notice.inactive'), strpos($html, 'Lizenzdatei fehlt'));
        $this->assertStringNotContainsString('Lizenzdatei fehlt', $this->render($license, ''));
    }

    /**
     * @param array<string, mixed>                                                     $license
     * @param array{text: string, url: string, linkLabel: string, security: bool}|null $update
     */
    private function render(array $license, string $plan, array|null $update = null, string $fileMissing = ''): string
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        // Wie in Contao: Vorlagen aus contao/templates/twig liegen im Namensraum @Contao.
        $loader = new FilesystemLoader();
        $loader->addPath(self::TEMPLATE_DIR, 'Contao');

        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);

        // Derselbe Kontext, den ModuleAiTagLicense::compile() setzt.
        $html = $twig->render('@Contao/be_netzhirsch_ai_tag_license.html.twig', [
            'labels' => LicenseLabels::build($translator, ['reason' => (string) $license['reason'], 'days_left' => (int) $license['days_left']]),
            'license' => $license,
            'licensePlan' => $plan,
            'licenseFile' => '/var/www/var/netzhirsch-ai-tag/license.json',
            'licenseFileMissing' => $fileMissing,
            'actionUrl' => '/contao?do=netzhirsch_ai_tag_license&rt=token',
            'referer' => '/contao',
            'backTitle' => 'Zurueck',
            'backLabel' => 'Zurueck',
            'messages' => '',
            'update' => $update,
        ]);

        // Die Praefixe der Uebersetzungsschluessel stehen in der Ausgabe, weil die
        // Attrappe die Kennung zurueckgibt - genau daran laesst sich pruefen, welcher
        // Zweig gerendert wurde.
        return str_replace('netzhirsch_ai_tag.license.', '', $html);
    }
}
