<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Image;

/**
 * Das Aussehen der Kennzeichnung, gebuendelt an einer Stelle.
 *
 * Wichtig ist der Fingerabdruck: jede dieser Einstellungen veraendert das
 * erzeugte Bild, deshalb geht er in die eingefrorene Imagine-Option und damit in
 * Contaos Cache-Schluessel ein. Ohne ihn behielten bereits erzeugte Bilder nach
 * einer Design-Aenderung ihr altes Aussehen.
 */
final class TagStyle
{
    public const STYLE_BOX = 'box';

    public const STYLE_OUTLINE = 'outline';

    public const STYLE_PLAIN = 'plain';

    /**
     * "AI" in einem duennen Kreis ohne Flaeche (mit circle_fill auf einer Scheibe) -
     * unabhaengig von Sprache, Art und eigenem Wortlaut. Die ausfuehrliche Fassung
     * steht weiterhin im Alt-Text.
     */
    public const STYLE_CIRCLE = 'circle';

    public const STYLES = [self::STYLE_BOX, self::STYLE_OUTLINE, self::STYLE_PLAIN, self::STYLE_CIRCLE];

    /**
     * Inschrift des Kreises. "AI" ist die Abkuerzung, die die EU-Kommission fuer
     * Kennzeichnungen vorsieht - auch auf deutschsprachigen Seiten.
     */
    public const CIRCLE_LABEL = 'AI';

    /**
     * Kennung der gefuellten Scheibe im Fingerabdruck. Haengt nur bei style: circle
     * mit circle_fill an, damit alle bisherigen Fingerabdruecke - und damit alle
     * bereits erzeugten Bilder - unveraendert bleiben.
     */
    public const CIRCLE_FILL_MARK = '+fill';

    /**
     * Kreisdurchmesser relativ zur Textbreite und Strichstaerke relativ zur Schriftgroesse.
     */
    public const CIRCLE_DIAMETER_RATIO = 1.55;

    public const CIRCLE_STROKE_RATIO = 0.06;

    /**
     * Wie RENDER_REVISION, aber nur fuer den Kreis: geht allein bei style: circle in
     * den Fingerabdruck ein, damit eine Korrektur am Kreis nicht saemtliche Bilder
     * der anderen Stile neu erzeugen laesst. Ebenso hochzaehlen, wenn sich eine der
     * CIRCLE_*-Konstanten aendert.
     *
     * 2: "AI" sass bis zu knapp einen Pixel neben der Kreismitte (1.4.0).
     */
    public const CIRCLE_REVISION = 2;

    /**
     * Fassung des Zeichnens selbst. Geht in den Fingerabdruck und damit in den
     * Cache-Schluessel ein und wird hochgezaehlt, wenn sich das Aussehen OHNE Aenderung der
     * Konfiguration aendert - etwa durch eine Korrektur im Renderer. Sonst blieben die
     * damit falsch erzeugten Bilder unter genau dem Pfad liegen, den die richtigen
     * bekaemen, und Contao lieferte sie weiter als Cache-Treffer aus.
     *
     * 2: Schriftgroesse in Pixeln statt in Punkten (Label war ein Drittel zu gross); davor
     *    war ausserdem ein Bild ohne Schrift als gekennzeichnet abgelegt worden.
     * 3: Das Label wird verkleinert, bis es ins Bild passt, und faellt dann auf
     * die Kurzform
     *    zurueck, statt ganz zu entfallen; auf schmalen Bannern und bei laengerem Wortlaut
     *    stand vorher gar nichts im Bild.
     */
    public const RENDER_REVISION = 3;

    private string|null $fingerprint = null;

    public function __construct(
        public readonly string $style = self::STYLE_BOX,
        public readonly string|null $textColor = null,
        public readonly string|null $boxColor = null,
        public readonly int $boxOpacity = 60,
        public readonly float $cornerRadius = 0.25,
        public readonly float $paddingRatio = 0.45,
        public readonly float $marginRatio = 0.5,
        public readonly bool $uppercase = false,
        public readonly int $minFontSize = 11,
        public readonly float $relativeFontSize = 0.022,
        public readonly int $maxFontSize = 48,
        public readonly float $maxBoxWidth = 0.65,
        public readonly float $maxBoxHeight = 0.3,
        public readonly int $minWidth = 0,
        public readonly int $minHeight = 0,
        public readonly bool $circleFill = false,
    ) {
    }

    /**
     * Wunschgroesse relativ zur Bildbreite, aber nie unter der Lesbarkeitsgrenze und
     * nie so gross, dass das Label auf grossen Bildern zum Bildelement wird.
     */
    public function fontSize(int $imageWidth): int
    {
        return max($this->minFontSize, min($this->maxFontSize, (int) round($imageWidth * $this->relativeFontSize)));
    }

    public function isCircle(): bool
    {
        return self::STYLE_CIRCLE === $this->style;
    }

    /**
     * Kreis mit Flaeche: eine Scheibe in box_color mit box_opacity unter Schrift und
     * Ring. Ausserhalb von style: circle wirkt circle_fill nicht.
     */
    public function isFilledCircle(): bool
    {
        return $this->circleFill && $this->isCircle();
    }

    public function isTooSmall(int $width, int $height): bool
    {
        return $width < $this->minWidth || $height < $this->minHeight;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint ??= substr(
            sha1(
                implode(
                    '|',
                    [
                        self::RENDER_REVISION,
                        $this->isCircle() ? $this->style.'@'.self::CIRCLE_REVISION.($this->circleFill ? self::CIRCLE_FILL_MARK : '') : $this->style,
                        $this->textColor ?? 'auto',
                        $this->boxColor ?? 'auto',
                        $this->boxOpacity,
                        $this->cornerRadius,
                        $this->paddingRatio,
                        $this->marginRatio,
                        $this->uppercase ? '1' : '0',
                        $this->minFontSize,
                        $this->relativeFontSize,
                        $this->maxFontSize,
                        $this->maxBoxWidth,
                        $this->maxBoxHeight,
                        $this->minWidth,
                        $this->minHeight,
                    ],
                ),
            ),
            0,
            8,
        );
    }
}
