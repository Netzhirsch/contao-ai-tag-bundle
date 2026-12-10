<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Tests\Image;

use Netzhirsch\ContaoAiTagBundle\Image\TagStyle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TagStyleTest extends TestCase
{
    /**
     * Die Render-Revision haengt im Fingerabdruck: ohne sie blieben nach einer Korrektur im
     * Renderer die falsch erzeugten Bilder unter dem Pfad der richtigen im Cache liegen.
     * Revision 2 ist die Korrektur der Schriftgroesse (Pixel statt Punkte).
     *
     * Die Konstante selbst wird nicht verglichen: PHPStan wertet den Vergleich mit
     * einer Konstanten als immer wahr und bricht ab.
     */
    public function testTheRenderRevisionIsPartOfTheFingerprint(): void
    {
        // Dieselbe Konfiguration, aber ein anderer Fingerabdruck als vor der Revision:
        // der alte Wert war der Hash ueber die Einstellungen allein.
        $withoutRevision = substr(sha1(implode('|', [
            TagStyle::STYLE_BOX, 'auto', 'auto', 60, 0.25, 0.45, 0.5, '0', 11, 0.03, 48, 0.65, 0.3, 0, 0,
        ])), 0, 8);

        // Mit dem frueheren Standard der Schriftgroesse verglichen, damit allein die
        // Revision den Unterschied macht - der heutige Standard (0.022) wuerde ihn
        // ohnehin erzeugen.
        $this->assertNotSame($withoutRevision, (new TagStyle(relativeFontSize: 0.03))->fingerprint());
    }

    /**
     * circle_fill kam in 1.7.0 dazu. Ohne die Option muessen alle Fingerabdruecke
     * bleiben, wie sie waren, sonst erzeugte das Update jedes gekennzeichnete Bild
     * neu. Die Werte sind die von 1.6.0.
     */
    public function testWithoutCircleFillTheFingerprintsAreThoseOfBefore(): void
    {
        $this->assertSame('b0d29ec1', (new TagStyle())->fingerprint());
        $this->assertSame('4f089056', (new TagStyle(style: TagStyle::STYLE_CIRCLE))->fingerprint());

        // Ausserhalb des Kreises hat die Option keine Wirkung - also auch keinen neuen Cache.
        $this->assertSame('b0d29ec1', (new TagStyle(circleFill: true))->fingerprint());
        $this->assertFalse((new TagStyle(circleFill: true))->isFilledCircle());
    }

    public function testTheFilledCircleGetsItsOwnFingerprint(): void
    {
        $filled = new TagStyle(style: TagStyle::STYLE_CIRCLE, circleFill: true);

        $this->assertTrue($filled->isFilledCircle());
        $this->assertNotSame('4f089056', $filled->fingerprint());
    }

    /**
     * Der Standard: 2,2 % der Bildbreite. Bei 3 % belegte das Label mit dem
     * Standardwortlaut gut ein Fuenftel der Bildbreite und wirkte auf Teasern und
     * Artikelbildern zu gross; mit 2,2 % sind es etwa 15 %. Der Test haelt den Wert
     * fest, damit er nicht unbemerkt wandert.
     */
    public function testTheDefaultFontSizeIsTwoPointTwoPercentOfTheWidth(): void
    {
        $style = new TagStyle();

        $this->assertSame(0.022, $style->relativeFontSize);
        $this->assertSame(29, $style->fontSize(1296));
        $this->assertSame(12, $style->fontSize(552));
    }

    public function testCapsTheFontSizeOnLargeImages(): void
    {
        $style = new TagStyle(minFontSize: 11, relativeFontSize: 0.03, maxFontSize: 48);

        $this->assertSame(11, $style->fontSize(200), 'Untergrenze: 6px waeren unlesbar.');
        $this->assertSame(36, $style->fontSize(1200), 'Dazwischen gilt der relative Wert.');
        $this->assertSame(48, $style->fontSize(4000), 'Ohne Deckel waeren es 120px und das Label ein Bildelement.');
    }

    public function testMinimumDimensions(): void
    {
        $style = new TagStyle(minWidth: 320, minHeight: 200);

        $this->assertTrue($style->isTooSmall(319, 400));
        $this->assertTrue($style->isTooSmall(400, 199));
        $this->assertFalse($style->isTooSmall(320, 200));
        $this->assertFalse((new TagStyle())->isTooSmall(1, 1), 'Ohne Konfiguration greift die Pruefung nicht.');
    }

    /**
     * Der Fingerabdruck landet im Cache-Schluessel. Aendert er sich bei einer
     * Design-Aenderung nicht, behalten bereits erzeugte Bilder ihr altes Aussehen.
     */
    #[DataProvider('changedStyleProvider')]
    public function testFingerprintChangesWithEveryVisibleSetting(TagStyle $changed): void
    {
        $this->assertNotSame((new TagStyle())->fingerprint(), $changed->fingerprint());
    }

    /**
     * @return iterable<string, array{TagStyle}>
     */
    public static function changedStyleProvider(): iterable
    {
        yield 'Stil' => [new TagStyle(style: TagStyle::STYLE_OUTLINE)];
        yield 'Kreis' => [new TagStyle(style: TagStyle::STYLE_CIRCLE)];
        yield 'Textfarbe' => [new TagStyle(textColor: '#ff0000')];
        yield 'Flaechenfarbe' => [new TagStyle(boxColor: '#ff0000')];
        yield 'Deckkraft' => [new TagStyle(boxOpacity: 80)];
        yield 'Eckenradius' => [new TagStyle(cornerRadius: 0.5)];
        yield 'Innenabstand' => [new TagStyle(paddingRatio: 0.6)];
        yield 'Aussenabstand' => [new TagStyle(marginRatio: 1.0)];
        yield 'Grossbuchstaben' => [new TagStyle(uppercase: true)];
        yield 'Mindestschrift' => [new TagStyle(minFontSize: 12)];
        yield 'Relative Schrift' => [new TagStyle(relativeFontSize: 0.04)];
        yield 'Maximale Schrift' => [new TagStyle(maxFontSize: 64)];
        yield 'Maximale Breite' => [new TagStyle(maxBoxWidth: 0.8)];
        yield 'Maximale Hoehe' => [new TagStyle(maxBoxHeight: 0.4)];
        yield 'Mindestbreite' => [new TagStyle(minWidth: 320)];
        yield 'Mindesthoehe' => [new TagStyle(minHeight: 200)];
    }

    public function testFingerprintIsStableForTheSameSettings(): void
    {
        $this->assertSame(
            (new TagStyle(style: TagStyle::STYLE_PLAIN, uppercase: true))->fingerprint(),
            (new TagStyle(style: TagStyle::STYLE_PLAIN, uppercase: true))->fingerprint(),
        );
    }
}
