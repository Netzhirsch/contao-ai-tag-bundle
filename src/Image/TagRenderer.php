<?php

declare(strict_types=1);

namespace Netzhirsch\ContaoAiTagBundle\Image;

use Contao\Image\Metadata\ImageMetadata;
use Contao\Image\Metadata\MetadataReaderWriter;
use Imagine\Image\AbstractFont;
use Imagine\Image\Box;
use Imagine\Image\FontInterface;
use Imagine\Image\ImageInterface as ImagineImageInterface;
use Imagine\Image\ImagineInterface;
use Imagine\Image\Palette\Color\ColorInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Image\Point;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Brennt die Kennzeichnung in eine bereits fertig skalierte Bilddatei.
 *
 * Bewusst nach dem Resize und nicht davor: nur so ist die Schriftgroesse relativ
 * zur ausgelieferten Bildgroesse und damit lesbar. Nach dem Zeichnen werden die
 * per Contao-Bildgroesse konfigurierten Copyright-Metadaten wieder angewandt,
 * weil das erneute Speichern sie sonst verwirft.
 */
final class TagRenderer
{
    /**
     * Ergebnis von fit(): der volle Wortlaut passt, nur die Kurzform passt, nichts passt.
     */
    public const FIT_FULL = 'full';

    public const FIT_SHORT = 'short';

    public const FIT_NONE = 'none';

    /**
     * Qualitaets-Schluessel, die vor dem zweiten Speichern zurueckgesetzt werden,
     * damit die Zielqualitaet der Bildgroesse und nicht die angehobene erste
     * Kodierung greift.
     */
    private const QUALITY_KEYS = [
        'quality',
        'jpeg_quality',
        'webp_quality',
        'avif_quality',
        'heic_quality',
        'jxl_quality',
        'png_compression_level',
    ];

    private const OPAQUE = 100;

    public function __construct(
        private readonly ImagineInterface $imagine,
        private readonly MetadataReaderWriter $metadataReaderWriter,
        private readonly FontLocator $fontLocator,
        private readonly Filesystem $filesystem,
        private readonly TagStyle $style,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    /**
     * @param array<string, mixed>        $imagineOptions    Optionen des Resize-Vorgangs
     * @param array<string, array<mixed>> $preserveCopyright Metadatenfelder der Bildgroesse
     *
     * @return bool true, wenn die Kennzeichnung eingebrannt wurde
     */
    public function apply(string $path, AiTagOptions $tag, array $imagineOptions, array $preserveCopyright = []): bool
    {
        $font = $this->fontLocator->locate();

        if (!is_file($path) || !is_writable($path)) {
            $this->logger?->warning(\sprintf('Bilddatei "%s" ist fuer die KI-Kennzeichnung nicht schreibbar.', $path));

            return false;
        }

        try {
            $image = $this->imagine->open($path);
        } catch (\Throwable $exception) {
            $this->logger?->warning(\sprintf('Bild "%s" konnte fuer die KI-Kennzeichnung nicht geoeffnet werden: %s', $path, $exception->getMessage()));

            return false;
        }

        // Ohne Schrift wird nicht gezeichnet, aber trotzdem neu gespeichert: frueher
        // stieg die Methode hier vorzeitig aus, und die Datei blieb bei der angehobenen
        // ersten Kodierung liegen - ungekennzeichnet UND deutlich groesser als noetig.
        $drawn = null !== $font && $this->draw($image, $tag, $font, $path);

        // Auch ohne Overlay neu speichern: die Datei traegt sonst die angehobene erste
        // Kodierung statt der Zielqualitaet der Bildgroesse.
        $this->save($image, $path, $tag, $imagineOptions, $preserveCopyright);

        return $drawn;
    }

    /**
     * Ob ueberhaupt eine TrueType-Schrift zur Verfuegung steht. Ohne sie kann nichts
     * eingebrannt werden - unabhaengig von Lizenz und Bildgroesse. Das Backend und
     * der Resizer fragen hier, statt es aus einem stillen Fehlschlag abzuleiten.
     */
    public function canDraw(): bool
    {
        return null !== $this->fontLocator->locate();
    }

    /**
     * Pfad der verwendeten Schrift, fuer die Konsolenausgabe ('' = keine gefunden).
     */
    public function fontPath(): string
    {
        return $this->fontLocator->locate() ?? '';
    }

    /**
     * Prueft ohne zu zeichnen, ob die Kennzeichnung in der angegebenen Groesse lesbar
     * waere. Grundlage fuer die Backend-Warnung bei zu kleinen Bildgroessen.
     */
    public function isLegible(int $width, int $height, string $text, string $shortText = ''): bool
    {
        return self::FIT_NONE !== $this->fit($width, $height, $text, $shortText);
    }

    /**
     * Was in dieser Bildgroesse eingebrannt wuerde: der volle Wortlaut, nur die
     * Kurzform (FIT_SHORT) oder nichts. Grundlage der Ampel im Backend; entscheidet
     * nach derselben Regel wie das Zeichnen.
     */
    public function fit(int $width, int $height, string $text, string $shortText = ''): string
    {
        $font = $this->fontLocator->locate();

        if (null === $font || $this->style->isTooSmall($width, $height)) {
            return self::FIT_NONE;
        }

        // Im Kreis steht immer dasselbe kurze "AI": entweder passt es, oder nichts.
        if ($this->style->isCircle()) {
            return null !== $this->fitFontSize($font, TagStyle::CIRCLE_LABEL, $width, $height) ? self::FIT_FULL : self::FIT_NONE;
        }

        if (null !== $this->fitFontSize($font, $this->label($text), $width, $height)) {
            return self::FIT_FULL;
        }

        if ('' !== $shortText && null !== $this->fitFontSize($font, $this->label($shortText), $width, $height)) {
            return self::FIT_SHORT;
        }

        return self::FIT_NONE;
    }

    /**
     * Die Schriftgroesse in Pixeln, mit der das Label ins Bild passt: die
     * Wunschgroesse, wenn es damit passt, sonst schrittweise kleiner bis zur
     * Untergrenze (min_font_size). null, wenn es auch dort nicht passt.
     *
     * Frueher entfiel das Label ganz, sobald es mit der Wunschgroesse zu breit oder
     * zu hoch geworden waere. Auf einem schmalen Banner (1920 x 240 px) oder bei
     * laengerem Wortlaut ("Mit KI erzeugt und nachtraeglich bearbeitet") stand dann
     * gar nichts im Bild, und erfahren hat es niemand. Ein kleineres Label ist besser
     * als keines: die Grenzen max_box_width und max_box_height bleiben, sie
     * verkleinern jetzt statt zu streichen.
     */
    private function fitFontSize(string $fontFile, string $label, int $width, int $height): int|null
    {
        $color = (new RGB())->color('#000000', self::OPAQUE);

        for ($size = $this->style->fontSize($width); $size >= max(1, $this->style->minFontSize); --$size) {
            $box = $this->font($fontFile, $size, $color)->box($label);

            if ($this->fits($box->getWidth(), $box->getHeight(), $size, $width, $height)) {
                return $size;
            }
        }

        return null;
    }

    private function draw(ImagineImageInterface $image, AiTagOptions $tag, string $font, string $path): bool
    {
        $width = $image->getSize()->getWidth();
        $height = $image->getSize()->getHeight();

        if ($this->style->isTooSmall($width, $height)) {
            $this->logger?->info(\sprintf('KI-Kennzeichnung fuer "%s" ausgelassen: %dx%d px liegt unter der konfigurierten Mindestgroesse.', $path, $width, $height));

            return false;
        }

        $text = $this->style->isCircle() ? TagStyle::CIRCLE_LABEL : $this->label($tag->text);
        $fontSize = $this->fitFontSize($font, $text, $width, $height);

        // Passt der volle Wortlaut auch in der kleinsten Schriftgroesse nicht, kommt vor dem
        // Weglassen noch die Kurzform ("KI"): ein kurzes Label ist besser als gar keines.
        if (null === $fontSize && '' !== $tag->shortText && !$this->style->isCircle()) {
            $shortLabel = $this->label($tag->shortText);
            $fontSize = $this->fitFontSize($font, $shortLabel, $width, $height);

            if (null !== $fontSize) {
                $text = $shortLabel;
                $this->logger?->info(\sprintf('KI-Kennzeichnung fuer "%s": bei %dx%d px nur die Kurzform "%s".', $path, $width, $height, $text));
            }
        }

        if (null === $fontSize) {
            $this->logger?->info(\sprintf(
                'KI-Kennzeichnung fuer "%s" ausgelassen: bei %dx%d px passt das Label auch in der kleinsten Schriftgroesse (%d px) nicht ins Bild.',
                $path,
                $width,
                $height,
                $this->style->minFontSize,
            ));

            return false;
        }

        $corner = AiTagOptions::POSITION_AUTO === $tag->corner ? AiTagOptions::POSITION_TOP_RIGHT : $tag->corner;

        $palette = $image->palette();
        $isDarkBackground = $this->averageLuminance($image, $corner) < 128;

        $textHex = $this->style->textColor ?? ($isDarkBackground ? '#ffffff' : '#000000');
        $textColor = $palette->color($textHex, self::OPAQUE);
        $fontObject = $this->font($font, $fontSize, $textColor);

        // Imagines eigene Schnittstellen passen nicht zusammen: font() liefert ein
        // FontInterface, text() verlangt eine AbstractFont. Alle mitgelieferten Treiber
        // liefern AbstractFont - ein fremder Treiber koennte es nicht.
        if (!$fontObject instanceof AbstractFont) {
            $this->logger?->warning(\sprintf('Der Imagine-Treiber liefert eine Schrift vom Typ %s, mit der nicht gezeichnet werden kann.', $fontObject::class));

            return false;
        }

        $textBox = $fontObject->box($text);
        $padding = $this->padding($fontSize);

        [$boxWidth, $boxHeight] = $this->frame($textBox->getWidth(), $textBox->getHeight(), $fontSize);
        $margin = (int) round($fontSize * $this->style->marginRatio);

        [$x, $y] = match ($corner) {
            AiTagOptions::POSITION_TOP_LEFT => [$margin, $margin],
            AiTagOptions::POSITION_BOTTOM_LEFT => [$margin, $height - $boxHeight - $margin],
            AiTagOptions::POSITION_BOTTOM_RIGHT => [$width - $boxWidth - $margin, $height - $boxHeight - $margin],
            default => [$width - $boxWidth - $margin, $margin],
        };

        $x = max(0, $x);
        $y = max(0, $y);

        if ($this->style->isCircle()) {
            $fillHex = $this->style->isFilledCircle() ? ($this->style->boxColor ?? $this->contrastTo($textHex)) : null;
            $this->drawCircle($image, $fontObject, $text, $textBox->getWidth(), $textBox->getHeight(), $x, $y, $boxWidth, $fontSize, $textHex, $fillHex);

            return true;
        }

        if (TagStyle::STYLE_BOX === $this->style->style) {
            $boxColor = $palette->color(
                $this->style->boxColor ?? ($isDarkBackground ? '#000000' : '#ffffff'),
                $this->style->boxOpacity,
            );

            $this->drawBox($image, $x, $y, min($width - 1, $x + $boxWidth), min($height - 1, $y + $boxHeight), $boxHeight, $boxColor);
        }

        if (TagStyle::STYLE_OUTLINE === $this->style->style) {
            $this->drawOutline($image, $text, $font, $fontSize, $x + $padding, $y + $padding, $isDarkBackground, $palette);
        }

        $image->draw()->text($text, $fontObject, new Point($x + $padding, $y + $padding));

        return true;
    }

    /**
     * Zeichnet die Label-Flaeche, bei Bedarf mit runden Ecken.
     *
     * Die Teilflaechen duerfen sich nicht ueberlappen: die Flaeche ist
     * halbtransparent, und uebereinander gezeichnete Teile wuerden an den Nahtstellen
     * doppelt aufgetragen und als dunklere Kanten sichtbar. Deshalb drei Rechtecke
     * ohne Ueberschneidung und vier Kreissegmente in den verbleibenden Ecken.
     */
    private function drawBox(ImagineImageInterface $image, int $x1, int $y1, int $x2, int $y2, int $boxHeight, ColorInterface $color): void
    {
        $drawer = $image->draw();
        $radius = (int) round($boxHeight * $this->style->cornerRadius);
        $radius = max(0, min($radius, (int) floor(min($x2 - $x1, $y2 - $y1) / 2)));

        if ($radius < 1) {
            $drawer->rectangle(new Point($x1, $y1), new Point($x2, $y2), $color, true);

            return;
        }

        $drawer->rectangle(new Point($x1, $y1 + $radius), new Point($x2, $y2 - $radius), $color, true);
        $drawer->rectangle(new Point($x1 + $radius, $y1), new Point($x2 - $radius, $y1 + $radius - 1), $color, true);
        $drawer->rectangle(new Point($x1 + $radius, $y2 - $radius + 1), new Point($x2 - $radius, $y2), $color, true);

        // Die Kreissegmente muessen exakt in den verbleibenden Ecken landen. Ein
        // gefuellter Bogen zeichnet bis zu seinem Mittelpunkt einschliesslich, deshalb
        // liegt der Mittelpunkt einen Pixel innerhalb und der Durchmesser ist ungerade -
        // sonst ueberlappt jede Ecke die Rechtecke um eine Reihe und diese Naht wird bei
        // halbtransparenter Flaeche als dunklere Linie sichtbar.
        $diameter = new Box(2 * $radius - 1, 2 * $radius - 1);
        $left = $x1 + $radius - 1;
        $right = $x2 - $radius + 1;
        $top = $y1 + $radius - 1;
        $bottom = $y2 - $radius + 1;

        foreach (
            [
                [$left, $top, 180, 270],
                [$right, $top, 270, 360],
                [$left, $bottom, 90, 180],
                [$right, $bottom, 0, 90],
            ] as [$centerX, $centerY, $start, $end]
        ) {
            $drawer->pieSlice(new Point($centerX, $centerY), $diameter, $start, $end, $color, true);
        }
    }

    /**
     * Kontur statt Flaeche: der Text wird in der Gegenfarbe leicht versetzt mehrfach
     * gezeichnet, darueber liegt spaeter der eigentliche Text.
     */
    private function drawOutline(ImagineImageInterface $image, string $text, string $font, int $fontSize, int $x, int $y, bool $isDarkBackground, mixed $palette): void
    {
        $outlineColor = $palette->color($this->style->boxColor ?? ($isDarkBackground ? '#000000' : '#ffffff'), self::OPAQUE);
        $outlineFont = $this->font($font, $fontSize, $outlineColor);

        if (!$outlineFont instanceof AbstractFont) {
            return;
        }

        $offset = max(1, (int) round($fontSize * 0.07));

        foreach ([[-1, -1], [0, -1], [1, -1], [-1, 0], [1, 0], [-1, 1], [0, 1], [1, 1]] as [$dx, $dy]) {
            $image->draw()->text($text, $outlineFont, new Point(max(0, $x + $dx * $offset), max(0, $y + $dy * $offset)));
        }
    }

    /**
     * Legt eine Schrift an. Die Konfiguration spricht von PIXELN (min_font_size,
     * max_font_size, relative_font_size), Imagine rechnet aber in PUNKTEN bei 96 dpi
     * - GD fest, und Imagick wird von Imagine ausdruecklich darauf angeglichen. Ohne
     * Umrechnung wurde eine Schrift von 39 "Pixeln" als 39 pt, also 52 px,
     * gezeichnet: ein Drittel zu gross, und das Label deckte gut ein Viertel der
     * Bildbreite ab.
     *
     * Auf ganze Punkte gerundet: Imagicks aeltere Zweige schneiden die Groesse
     * ohnehin auf eine ganze Zahl ab, und ein Bruchteil wuerde dort je nach
     * Gleitkommafehler um einen Pixel schwanken.
     */
    private function font(string $file, int $pixels, ColorInterface $color): FontInterface
    {
        return $this->imagine->font($file, max(1, (int) round($pixels * 72 / 96)), $color);
    }

    /**
     * Schwarz zu heller, Weiss zu dunkler Schrift - fuer die Scheibe des Kreises,
     * wenn box_color fehlt. Am Untergrund ausgerichtet wie beim Kasten waere hier
     * falsch: mit fester Textfarbe ergaebe das auf hellem Bild weisse Schrift auf
     * weisser Scheibe.
     */
    private function contrastTo(string $hex): string
    {
        $digits = ltrim($hex, '#');

        // Die Konfiguration erlaubt auch die Kurzform #fff.
        if (3 === \strlen($digits)) {
            $digits = $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2];
        }

        $rgb = array_map(hexdec(...), str_split(str_pad($digits, 6, '0'), 2));
        $luminance = 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];

        return $luminance >= 128 ? '#000000' : '#ffffff';
    }

    private function label(string $text): string
    {
        return $this->style->uppercase ? mb_strtoupper($text) : $text;
    }

    private function padding(int $fontSize): int
    {
        return TagStyle::STYLE_BOX === $this->style->style ? (int) round($fontSize * $this->style->paddingRatio) : 0;
    }

    private function fits(int $textWidth, int $textHeight, int $fontSize, int $imageWidth, int $imageHeight): bool
    {
        [$frameWidth, $frameHeight] = $this->frame($textWidth, $textHeight, $fontSize);

        return $frameWidth <= $imageWidth * $this->style->maxBoxWidth
            && $frameHeight <= $imageHeight * $this->style->maxBoxHeight;
    }

    /**
     * Aussenmass des Labels: der Text mit Innenabstand oder - beim Kreis - dessen
     * Durchmesser. Der richtet sich nach der Textbreite, weil die bei beiden Treibern
     * verlaesslich ist; die gemeldete Hoehe ist bei Imagick die ganze Zeilenhoehe,
     * bei GD nur die der Glyphen.
     *
     * @return array{int, int}
     */
    private function frame(int $textWidth, int $textHeight, int $fontSize): array
    {
        if ($this->style->isCircle()) {
            $diameter = (int) ceil($textWidth * TagStyle::CIRCLE_DIAMETER_RATIO);

            return [$diameter, $diameter];
        }

        $padding = $this->padding($fontSize);

        return [$textWidth + 2 * $padding, $textHeight + 2 * $padding];
    }

    /**
     * "AI" in einem duennen Kreis ohne Flaeche.
     *
     * Der Ring wird Pixel fuer Pixel mit Kantenglaettung gesetzt statt ueber Imagines
     * ellipse(): GD ignoriert dort die Strichstaerke und glaettet nur einpixelige
     * Linien, ein duenner Ring saehe gezackt aus und je nach Treiber anders. Der Text
     * wird auf die Mitte seiner tatsaechlichen Glyphen gesetzt, nicht auf die der
     * gemeldeten Textbox - die liegt je nach Treiber unterschiedlich zur Grundlinie,
     * und "AI" saesse sonst sichtbar zu hoch oder zu tief im Kreis.
     *
     * Der Text laesst sich nur auf ganze Pixel setzen, der Ring dagegen beliebig fein.
     * Deshalb richtet sich der Ring nach der Lage des gesetzten Textes und nicht umgekehrt:
     * sonst blieb bis zu ein halber Pixel Rundungsfehler, zusammen mit der pixelgenauen
     * Messung knapp einer - bei 25 px Kreisdurchmesser sichtbar schief.
     */
    private function drawCircle(ImagineImageInterface $image, AbstractFont $font, string $text, int $textWidth, int $textHeight, int $x, int $y, int $diameter, int $fontSize, string $colorHex, string|null $fillHex = null): void
    {
        [$inkX, $inkY] = $this->inkCenter($font, $text, $textWidth, $textHeight, $fontSize);

        $textX = (int) round($x + $diameter / 2 - $inkX);
        $textY = (int) round($y + $diameter / 2 - $inkY);

        $centerX = $textX + $inkX;
        $centerY = $textY + $inkY;
        $outer = $diameter / 2;
        $inner = $outer - max(1.0, $fontSize * TagStyle::CIRCLE_STROKE_RATIO);
        $palette = $image->palette();
        $drawer = $image->draw();

        // Der Ring kann gegenueber dem vorgesehenen Feld um Bruchteile eines Pixels
        // verschoben sein, deshalb einen Pixel Rand mitnehmen.
        $minX = max(0, $x - 1);
        $minY = max(0, $y - 1);
        $maxX = min($image->getSize()->getWidth(), $x + $diameter + 1);
        $maxY = min($image->getSize()->getHeight(), $y + $diameter + 1);

        // Die Scheibe zuerst, damit Schrift und Ring darueber liegen. Sie reicht bis an
        // den Aussenrand des Rings und ist dort genauso kantengeglaettet.
        if (null !== $fillHex) {
            $fills = [];

            for ($px = $minX; $px < $maxX; ++$px) {
                for ($py = $minY; $py < $maxY; ++$py) {
                    $coverage = min(1.0, max(0.0, $outer - hypot($px + 0.5 - $centerX, $py + 0.5 - $centerY) + 0.5));
                    $alpha = (int) round($coverage * $this->style->boxOpacity);

                    if ($alpha < 1) {
                        continue;
                    }

                    $fills[$alpha] ??= $palette->color($fillHex, $alpha);
                    $drawer->dot(new Point($px, $py), $fills[$alpha]);
                }
            }
        }

        $drawer->text($text, $font, new Point($textX, $textY));
        $colors = [];

        for ($px = $minX; $px < $maxX; ++$px) {
            for ($py = $minY; $py < $maxY; ++$py) {
                $distance = hypot($px + 0.5 - $centerX, $py + 0.5 - $centerY);
                $coverage = min(1.0, max(0.0, $outer - $distance + 0.5)) - min(1.0, max(0.0, $inner - $distance + 0.5));
                $alpha = (int) round($coverage * self::OPAQUE);

                if ($alpha < 1) {
                    continue;
                }

                $colors[$alpha] ??= $palette->color($colorHex, $alpha);
                $drawer->dot(new Point($px, $py), $colors[$alpha]);
            }
        }
    }

    /**
     * Mitte der tatsaechlich gezeichneten Glyphen, relativ zum Zeichenpunkt. Gemessen
     * auf einer kleinen transparenten Leinwand, damit es fuer GD und Imagick
     * gleichermassen stimmt.
     *
     * Die Kanten werden feiner als auf einen Pixel bestimmt: eine nur zu 30 Prozent
     * gedeckte Randspalte zaehlt als 0,3 Pixel. Mit einer festen Schwelle schwankte
     * die gemessene Mitte je nach Kantenglaettung um bis zu einen halben Pixel.
     *
     * @return array{float, float}
     */
    private function inkCenter(AbstractFont $font, string $text, int $textWidth, int $textHeight, int $fontSize): array
    {
        $fallback = [$textWidth / 2, $textHeight / 2];
        $offset = $fontSize;

        try {
            $canvas = $this->imagine->create(
                new Box($textWidth + 2 * $offset, $textHeight + 2 * $offset),
                (new RGB())->color('#ffffff', 0),
            );
            $canvas->draw()->text($text, $font, new Point($offset, $offset));
        } catch (\Throwable) {
            return $fallback;
        }

        $width = $canvas->getSize()->getWidth();
        $height = $canvas->getSize()->getHeight();

        // Staerkste Deckung je Spalte und je Zeile (0 bis 1).
        $columns = [];
        $rows = [];

        for ($px = 0; $px < $width; ++$px) {
            for ($py = 0; $py < $height; ++$py) {
                $alpha = $canvas->getColorAt(new Point($px, $py))->getAlpha();

                // Ganz schwache Reste der Kantenglaettung verschoeben die Kante nur.
                if ($alpha < 5) {
                    continue;
                }

                $columns[$px] = max($columns[$px] ?? 0.0, $alpha / 100);
                $rows[$py] = max($rows[$py] ?? 0.0, $alpha / 100);
            }
        }

        if ([] === $columns) {
            return $fallback;
        }

        return [$this->inkMiddle($columns) - $offset, $this->inkMiddle($rows) - $offset];
    }

    /**
     * Mitte zwischen erster und letzter gedeckter Spalte (bzw. Zeile), die Randpixel
     * anteilig nach ihrer Deckung.
     *
     * @param array<int, float> $coverage
     */
    private function inkMiddle(array $coverage): float
    {
        $first = min(array_keys($coverage));
        $last = max(array_keys($coverage));

        return ($first + 1 - $coverage[$first] + $last + $coverage[$last]) / 2;
    }

    /**
     * @param array<string, mixed>        $imagineOptions
     * @param array<string, array<mixed>> $preserveCopyright
     */
    private function save(ImagineImageInterface $image, string $path, AiTagOptions $tag, array $imagineOptions, array $preserveCopyright): void
    {
        $metadata = $this->readMetadata($path);
        $saveOptions = $this->saveOptions($path, $tag, $imagineOptions);

        $directory = \dirname($path);
        $temporary = $this->filesystem->tempnam($directory, 'aitag');
        $withMetadata = $this->filesystem->tempnam($directory, 'aitag');
        $this->filesystem->chmod([$temporary, $withMetadata], 0666, umask());

        try {
            $image->save($temporary, $saveOptions);

            if ($preserveCopyright && $metadata->getAll()) {
                try {
                    $this->metadataReaderWriter->applyCopyrightToFile($temporary, $withMetadata, $metadata, $preserveCopyright);
                } catch (\Throwable) {
                    $this->filesystem->rename($temporary, $withMetadata, true);
                }
            } else {
                $this->filesystem->rename($temporary, $withMetadata, true);
            }

            $this->filesystem->rename($withMetadata, $path, true);
        } finally {
            $this->filesystem->remove([$temporary, $withMetadata]);
        }
    }

    /**
     * @param array<string, mixed> $imagineOptions
     *
     * @return array<string, mixed>
     */
    private function saveOptions(string $path, AiTagOptions $tag, array $imagineOptions): array
    {
        $options = $imagineOptions;
        unset($options[AiTagOptions::OPTION_KEY]);

        foreach (self::QUALITY_KEYS as $key) {
            unset($options[$key]);
        }

        $format = $options['format'] ?? strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $options['format'] = $format;
        $options['quality'] = $tag->quality;
        $options[$format.'_quality'] = $tag->quality;

        return $options;
    }

    private function readMetadata(string $path): ImageMetadata
    {
        try {
            return $this->metadataReaderWriter->parse($path);
        } catch (\Throwable) {
            return new ImageMetadata([]);
        }
    }

    private function averageLuminance(ImagineImageInterface $image, string $corner): int
    {
        $width = $image->getSize()->getWidth();
        $height = $image->getSize()->getHeight();

        $startX = str_contains($corner, 'right') ? (int) ($width * 0.6) : 0;
        $startY = str_contains($corner, 'bottom') ? (int) ($height * 0.82) : 0;
        $endX = min($width, $startX + max(1, (int) ($width * 0.4)));
        $endY = min($height, $startY + max(1, (int) ($height * 0.18)));

        $step = max(1, (int) round($width / 120));
        $sum = 0;
        $count = 0;

        for ($x = $startX; $x < $endX; $x += $step) {
            for ($y = $startY; $y < $endY; $y += $step) {
                try {
                    $color = $image->getColorAt(new Point($x, $y));
                } catch (\Throwable) {
                    continue;
                }

                $sum += (int) (
                    0.2126 * $color->getValue(ColorInterface::COLOR_RED)
                    + 0.7152 * $color->getValue(ColorInterface::COLOR_GREEN)
                    + 0.0722 * $color->getValue(ColorInterface::COLOR_BLUE)
                );
                ++$count;
            }
        }

        return $count > 0 ? (int) ($sum / $count) : 128;
    }
}
