# Changelog

Alle nennenswerten Änderungen an diesem Bundle. Das Format orientiert sich an
[Keep a Changelog](https://keepachangelog.com/de/1.1.0/), die Versionierung an
[Semantic Versioning](https://semver.org/lang/de/).

## [1.7.0] - 2026-12-10

### Hinzugefügt

- **Gefüllter Kreis: `circle_fill`.** Bei `style: circle` stand „AI“ bisher nur in einem
  dünnen Ring ohne Fläche. Mit `circle_fill: true` liegt darunter eine Scheibe in
  `box_color` mit `box_opacity`, etwa weißes „AI“ auf schwarzer Scheibe. Ohne `box_color`
  bekommt die Scheibe die Gegenfarbe zur Schrift. Ohne die Option bleibt alles wie bisher,
  auch die bereits erzeugten Bilder: ihr Cache-Schlüssel ändert sich nicht.

## [1.6.0] - 2026-11-30

### Hinzugefügt

- **Warnung bei verlorener Lizenzdatei.** Sind Dateien als KI markiert, aber auf diesem Server
  liegt kein Besitznachweis, sagen Lizenzseite und `netzhirsch:ai-tag:license status` das
  ausdrücklich, mit Servername und Pfad: Datei vom anderen App-Server oder aus dem Backup
  zurückholen, nicht neu aktivieren. Typische Ursachen sind ein Deployment, das `var/` leert,
  und ein zweiter App-Server.
- README: Das Lizenzverzeichnis muss Deployments überleben (etwa als `shared_dirs` bei
  Deployer), dazu die Begründung, warum die Lizenz nicht in der Datenbank liegt.

## [1.5.0] - 2026-11-30

### Hinzugefügt

- **Mehrere App-Server: `license_storage_dir`.** Die Lizenzdatei lag immer unter `var/` des
  jeweiligen Servers. Hinter einem Load Balancer kennzeichnete deshalb nur der Server, auf dem
  die Lizenz aktiviert worden war; auf den anderen blieben markierte Bilder ungekennzeichnet,
  je nachdem, wer die Seite renderte. Das Verzeichnis lässt sich jetzt auf gemeinsamen Speicher
  legen, absolut oder relativ zum Projektverzeichnis. Ohne Angabe bleibt alles wie bisher.
- **MCP: Einbrenn-Zustand je Server.** `netzhirsch_ai_tag_get` liefert einen Block `burn`: ob
  der antwortende Server gerade einbrennt, falls nicht warum (`license` mit dem Lizenzgrund wie
  `no_token`, oder `no_font`), und den Servernamen. Bisher sah eine markierte Datei per MCP
  gleich aus, ob eingebrannt wurde oder nicht. `netzhirsch_ai_tag_set` warnt beim Markieren mit
  `not_burnt`, wenn dieser Server nicht einbrennt.
- **Konsole:** `netzhirsch:ai-tag:license status` nennt den Server, für den der Zustand gilt.

### Behoben

- Die Lizenzdatei wird mit geteilter Sperre gelesen. Ein Bildaufruf konnte sonst genau während
  einer Erneuerung eine leere Datei sehen und das Bild ungekennzeichnet erzeugen.

## [1.4.1] - 2026-11-30

### Behoben

- **Kreis-Kennzeichnung: „AI“ saß nicht genau mittig.** Je nach Bildbreite lag es bis zu knapp
  einen Pixel neben der Kreismitte, bei kleinen Kreisen (um 25 px Durchmesser) sichtbar. Der Text
  ließ sich nur auf ganze Pixel setzen, und seine Kanten wurden nur pixelgenau gemessen. Jetzt
  richtet sich der Ring nach der Lage des gesetzten Textes, und die Kanten werden anteilig nach
  ihrer Deckung bestimmt. Bereits erzeugte Kreis-Bilder werden automatisch neu erzeugt; Bilder
  in den anderen Stilen bleiben unberührt.

## [1.4.0] - 2026-11-25

### Hinzugefügt

- **Kreis-Kennzeichnung (`style: circle`).** Im Bild steht nur „AI“ in einem dünnen Kreis ohne
  Fläche, in jeder Sprache. Kreis und Schrift haben die Textfarbe (`text_color` oder automatisch
  hell/dunkel). Art und eigener Wortlaut wirken sich auf das Bild nicht aus, der volle Wortlaut
  bleibt im Alt-Text. Der Ring wird geglättet gezeichnet und „AI“ auf die Mitte der Glyphen
  gesetzt, bei GD wie bei Imagick.

## [1.3.0] - 2026-11-23

### Hinzugefügt

- **Contao 6.0.** Das Bundle läuft auf Contao 6 (PHP 8.4, Symfony 8) – geprüft mit Contao 6.0.6
  in einer echten Installation: Migration, Dateiverwaltung, Protokoll, CSV-Export, Lizenzseite,
  Alt-Text und Einbrennen über den Deferred-Pfad. Contao 5.3 und 5.7 bleiben unterstützt.
  - Die Lizenzseite im Backend ist jetzt eine Twig-Vorlage (`be_netzhirsch_ai_tag_license.html.twig`);
    Contao 6 rendert keine `.html5`-Vorlagen mehr, die Seite brach dort ab. Contao 5 nimmt die
    Twig-Vorlage ebenso. Wer die alte `.html5` im eigenen `templates/` überschrieben hat, muss
    die Anpassung nach Twig übertragen.
  - Die Route des CSV-Exports nutzt `Symfony\Component\Routing\Attribute\Route` (die
    `Annotation`-Klasse gibt es in Symfony 8 nicht mehr).
  - CI: eigener Job PHP 8.4 / Contao 6.

### Behoben

- **Art, Position und Text der Kennzeichnung waren in der Dateiverwaltung nicht zu sehen.** Die
  Felder hingen als Unterpalette am Häkchen *KI-generierter oder mit KI bearbeiteter Inhalt* –
  aber die Dateiverwaltung (`DC_Folder`) wertet Unterpaletten auf keiner Contao-Version aus (5.3
  gar nicht, ab 5.7 findet sie den Datensatz nicht, weil die ID ein Pfad ist). Sichtbar blieb nur
  das Häkchen; Art, Position, Wortlaut, Vorschau und Abdeckungsampel ließen sich im Backend weder
  sehen noch ändern. Jetzt blendet ein Palette-Callback die Felder ein, sobald der Eintrag
  markiert ist; das Häkchen schickt das Formular dazu ab.
- **Der rote Lizenz-Hinweis (und die übrigen Hinweise) kam nach dem Speichern nicht an.** Die
  Dateiverwaltung rendert ihre Meldungen, bevor sie nach dem Speichern umleitet; was ein
  Speicher-Callback ablegt, ist dann schon verbraucht. Die Hinweise des Bundles werden jetzt über
  die Umleitung getragen.
- Lizenzseite: die Erläuterungen am Seitenende wurden auf eine Zeile mit Auslassungspunkten
  gekürzt; sie stehen jetzt vollständig da.

## [1.2.0] - 2026-11-09

**Update:** nach `composer update` die Datenbank aktualisieren (`contao:migrate` bzw. im Contao
Manager *Datenbank aktualisieren*) – drei neue Spalten, nur additiv. Bis dahin liefert das
Bundle weiter aus: Kennzeichnung und Alt-Text-Hinweis bleiben, es gilt „generiert“, und das
Protokoll schreibt ohne die Art. Der CSV-Export und das Bearbeiten der Markierung im Backend
brauchen die Spalten. Alle Labels werden beim nächsten Abruf neu erzeugt (kleiner, siehe unten).

### Hinzugefügt

- **Art der KI-Beteiligung: „generiert“ oder „bearbeitet“.** Die EU-Kommission unterscheidet bei
  ihren Icons zwischen „Fully AI-Generated“ (vollständig von KI erzeugt) und „Partially
  AI-Modified“ (vorhandenes, von Menschen erstelltes Material wurde teilweise mit KI verändert).
  „KI-generiert“ auf ein nur bearbeitetes Foto zu setzen behauptet mehr, als stimmt. Neu pro
  Datei und Ordner das Feld *Art der KI-Beteiligung*; der Standardwortlaut folgt der Art
  (`KI-generiert` / `KI-bearbeitet`, `AI-generated` / `AI-modified`), der Startpunkt der Website
  hat je Art ein eigenes Wortfeld, und die Art gilt auch für die Ordner-Vererbung. Bestehende
  Markierungen bleiben „generiert“ – die Spalte hat diesen Standard.
  - **Protokoll und Export** halten die Art fest: beim Setzen im Eintrag, bei einer Änderung als
    *Art geändert*. Der CSV-Export hat am Ende die Spalte *KI-Beteiligung*; der Stichtag nennt die
    Art, die an diesem Tag galt.
  - **Erkennung:** der IPTC-Wert `compositeWithTrainedAlgorithmicMedia` (KI-Material in ein
    vorhandenes Bild eingefügt) schlägt „bearbeitet“ vor, alles andere „generiert“; mit
    `detection: auto` wird die Art mitgesetzt und protokolliert.
  - **MCP:** `netzhirsch_ai_tag_set` nimmt `kind`, `get` und `list` nennen die Art.
  - Die Art ist durch den Voter und die Feldrechte geschützt wie die übrigen Felder.
- **Kurzform „KI“ / „AI“, wenn das Bild zu klein wird.** Passt der volle Wortlaut auch in der
  kleinsten Schriftgröße nicht, wird die Kurzform eingebrannt, statt das Label wegzulassen. „AI“
  ist die einzige Abkürzung, die die EU-Kommission für Labels vorsieht. Abschaltbar mit
  `short_text_fallback: false`; wer sie früher haben will, erhöht `min_font_size`. Die Ampel in
  der Dateiverwaltung zeigt dafür eine orange Stufe *nur Kurzform*, der Hinweis beim Markieren und
  die MCP-Warnung unterscheiden sie von „zu klein“.

### Geändert

- **Standardgröße 2,2 % statt 3 %** (`relative_font_size`). Mit dem Standardwortlaut belegt das
  Label damit etwa 15 % der Bildbreite statt gut einem Fünftel. Wer die alte Größe will, setzt
  `relative_font_size: 0.03`.
- Die Beschreibungen von `font_path` und `min_font_size` in der Konfiguration waren seit der
  mitgelieferten Schrift und dem Verkleinern veraltet.

### Behoben

- **Auf schmalen Bannern und bei längerem Wortlaut entfiel das Label ganz.** Wurde es mit der
  Wunschgröße breiter als `max_box_width` oder höher als `max_box_height`, wurde es nicht
  verkleinert, sondern gestrichen: auf einem 1920 × 240 px breiten Banner stand nichts im
  Bild, ebenso bei einem eigenen Text wie „Mit KI erzeugt und nachträglich bearbeitet“, und
  erfahren hat es niemand – ein Bild ohne Kennzeichnung ist das größere Risiko als ein
  kleineres Label. Jetzt wird die Schrift schrittweise verkleinert, höchstens bis
  `min_font_size`; erst wenn es auch dort nicht passt, entfällt das Label. Die Prüfung im
  Backend (`isLegible()`) entscheidet nach derselben Regel wie das Zeichnen. Die Bilder
  entstehen von selbst neu (Render-Revision 3).

## [1.1.2] - 2026-10-20

### Behoben

- **Die Startseite konnte mit einem `TypeError` abstürzen.** Die Twig-Funktion
  `netzhirsch_ai_tag_hint()` stand in der Figure-Komponente, die fast jede Seite mit Bild
  rendert, und verlangte als Argument `Figure|string|null`. Übergab ein Template etwas
  anderes – auf einer Installation ein `stdClass` –, warf sie einen `TypeError`, und die
  ganze Seite lieferte einen Fehler 500, wegen eines Hinweises, der höchstens hätte fehlen
  dürfen. Die Funktion nimmt jetzt jeden Wert an und liefert bei einem unbekannten „kein
  Hinweis“; auch der Zugriff auf den Dateipfad der Figure liegt im Schutz. Der Fehler stand
  seit der ersten Fassung im Code. Nachgestellt im Produktivmodus von Twig
  (`strict_variables` aus): mit dem alten Code stirbt der Fall mit genau dieser Meldung,
  jetzt rendert die Komponente.

## [1.1.1] - 2026-10-20

### Behoben

- **Das Label war ein Drittel zu groß.** Schriftgrößen sind in der Konfiguration in
  Pixeln angegeben (`min_font_size`, `relative_font_size`, `max_font_size`), Imagine rechnet
  aber in Punkten bei 96 dpi – GD fest, Imagick wird von Imagine darauf angeglichen. Eine
  Schrift von 39 „Pixeln“ wurde deshalb als 39 pt, also 52 px, gezeichnet; auf einem
  1296 px breiten Bild deckte das Label gut ein Viertel der Breite ab. Jetzt wird vor dem
  Zeichnen umgerechnet (Pixel × 0,75), an der einen Stelle, an der Schriften angelegt
  werden. **Alle Labels werden dadurch auf 75 % ihrer bisherigen Schriftgröße schrumpfen**;
  wer die alte Größe wollte, erhöht `relative_font_size` und `max_font_size` um ein Drittel.
- **Neu erzeugte Bilder nach einer Korrektur im Renderer.** Der Cache-Schlüssel eines Bildes
  enthielt bisher nur die Einstellungen, nicht die Fassung des Zeichnens. Eine Korrektur wie
  die obige – oder die der fehlenden Schrift – änderte den Pfad deshalb nicht: die falsch
  erzeugten Bilder blieben liegen, und Contao lieferte sie weiter aus. Der Fingerabdruck
  trägt jetzt eine Render-Revision (`TagStyle::RENDER_REVISION`), die bei jeder solchen
  Korrektur hochgezählt wird. Damit entstehen die Bilder nach diesem Update von selbst neu;
  **der Bild-Cache muss nicht mehr von Hand geleert werden.**

## [1.1.0] - 2026-10-20

### Geändert

- **Das Bundle liefert seine Schrift jetzt selbst mit (DejaVu Sans 2.37).** Bisher suchte es
  Systemschriften und scheiterte dort, wo es keine gibt oder PHP sie nicht lesen darf:
  auf Hostern mit `open_basedir` und in schlanken Containern. Die Bilder blieben dann
  ungekennzeichnet, ohne dass es auffiel. Jetzt braucht es keine Einstellung und kein
  Schriftpaket mehr, und das Label sieht auf jedem Server gleich aus. Die Suche nach
  Systemschriften entfällt. `font_path` bleibt für eine eigene Hausschrift; eine dort
  angegebene, aber fehlende Datei fällt nicht stillschweigend auf DejaVu zurück. Der
  Lizenztext der Schrift liegt bei (`resources/fonts/DejaVuSans-LICENSE.txt`).
- **Einmalig nach dem Update den Bild-Cache leeren**, wenn zuvor ohne Schrift
  gearbeitet wurde: die damals erzeugten Derivate sind ungekennzeichnet und liegen unter
  genau dem Pfad, den die korrekten bekämen – Contao würde sie als Treffer ausliefern.

### Behoben

- **Der Hinweis im Alt-Text fehlte in Templates, die nicht über die Figure-Komponente
  laufen.** Auf einer Übersichtsseite (Nachrichtenliste mit eigenem Projekt-Template) hatte
  dasselbe Bild keinen Hinweis, im Artikel dagegen schon. Das Bundle baute den Hinweis in
  `@Contao/component/_figure.html.twig` ein; ein Template, das seinen Alt-Text über
  `Figure::applyLegacyTemplateData()` bekommt und selbst ausgibt, läuft daran nie vorbei.
  Der Hinweis wird jetzt dort gesetzt, wo Contao die Metadaten einer Datei bestimmt
  (`FileMetadataEvent`, in 5.3 und 5.7 gleich) – und gilt damit in jedem Template, das den
  Alt-Text aus den Metadaten nimmt. Das Twig-Override bleibt als zweiter Weg erhalten und
  hängt nichts mehr an, was schon dasteht. Geprüft gegen den echten `FigureBuilder` unter
  Contao 5.7.11, in beiden Sprachen.
- **Ohne TrueType-Schrift entstand ein ungekennzeichnetes, zu großes Bild – und niemand
  erfuhr es.** Fehlte die Schrift, stieg `TagRenderer::apply()` vor dem Neuspeichern aus:
  die Datei blieb bei der angehobenen ersten Kodierung (Qualität 95) liegen, trug aber
  durch die eingefrorene Kennzeichnung einen eigenen Cache-Pfad. Gemeldet wurde das nur im
  Log. Jetzt legt der Resizer ohne Schrift gar kein „gekennzeichnetes" Bild mehr an, und
  `apply()` speichert auch ohne Schrift auf die Zielqualität. Der Fall war nirgends
  getestet: die Tests überspringen sich auf einem System ohne Schrift.
- **Der rote Lizenz-Hinweis in der Dateiverwaltung kam nur beim Umschalten der
  Markierung.** Wer eine bereits markierte Datei erneut speicherte, sah nichts und musste
  annehmen, es sei alles in Ordnung – obwohl nichts eingebrannt wurde. Die Hinweise
  erscheinen jetzt bei jedem Speichern einer markierten Datei; protokolliert wird weiterhin
  nur eine echte Änderung.
- **Die Schriftsuche scheiterte unter `open_basedir` lautstark und ohne Grund.** Jeder der
  Kandidatenpfade löste eine PHP-Warnung aus (Logflut), die eigentliche Fehlermeldung ging
  darin unter und nannte die Ursache nicht. Die Warnungen sind unterdrückt; die Meldung
  weist bei aktivem `open_basedir` darauf hin, dass die Schrift ins Projektverzeichnis
  muss. Gefunden auf einem Server, dessen Systemschrift für PHP gesperrt war.
- Fehlte die Schrift, behauptete die Dateiverwaltung stattdessen, das Bild sei „zu klein"
  (`isLegible()` liefert ohne Schrift immer `false`). Dafür gibt es jetzt einen eigenen
  Hinweis.

### Hinzugefügt

- `netzhirsch:ai-tag:license` zeigt die verwendete Schrift und sagt bei fehlender Schrift
  „wird NICHT eingebrannt (keine Schrift)" statt bei offenem Lizenz-Gate „wird
  eingebrannt" zuzusichern. Der Rückgabewert ist dann ebenfalls nicht mehr 0.

- **Hinweis auf eine neuere Fassung.** Der Lizenzserver kann in der Antwort auf
  `trial` und `renew` eine Version ankündigen; sie steht dann auf der Lizenzseite im
  Backend und in `netzhirsch:ai-tag:license`, bei einem sicherheitsrelevanten Release
  deutlicher dargestellt. Der Contao Manager zeigt Updates zwar auch an, aber nicht,
  ob eines sicherheitsrelevant ist – das transportiert die Composer-Metadatei nicht.
  Der Hinweis informiert und sonst nichts: er aktualisiert nichts selbst, blockiert
  nichts und berührt die Lizenzprüfung nicht. Auf einer Installation aus einem Branch
  (`dev-main`, `1.0.x-dev`) erscheint er nicht.

- **Versionsmeldung an den Lizenzserver.** Bei `trial` und `renew` gehen jetzt drei
  zusätzliche Angaben mit: die Version dieses Bundles, die Version von
  `contao/core-bundle` und die PHP-Version (`8.3.14`, ohne Distributions-Zusätze).
  Damit steht im Supportfall fest, welcher Stand läuft, ohne nachfragen zu müssen.
  Mehr wird nicht übertragen – kein Verzeichnis installierter Bundles, keine
  Seiten- oder Nutzungszahlen, keine Inhalte, keine Benutzerdaten. Die Felder sind
  additiv: ein älterer Serverstand ignoriert sie, ein ungültiger Wert wird vom
  Server verworfen statt gespeichert.

## [1.0.2] - 2026-08-17

### Behoben

- **Ein unbrauchbares Token in `license.json` konnte die Bildauslieferung anhalten.**
  `sodium_crypto_sign_verify_detached()` wirft eine Ausnahme, wenn die Signatur nicht
  genau 64 Bytes lang ist, statt `false` zurückzugeben – und der Aufruf des Lizenz-Gates
  im Resizer lag außerhalb der Absicherung. Ein abgeschnittenes oder halb geschriebenes
  Token hätte damit jede Seite mit Bild auf einen Fehler 500 gesetzt. Die Signaturlänge
  wird jetzt vorher geprüft, der Aufruf ist zusätzlich abgesichert, und die
  Lizenzprüfung liegt im Resizer und im Vorschaufeld mit im Schutz: im Zweifel entsteht
  das Bild ohne Kennzeichnung, aber es entsteht. Gefunden von einem neuen Fuzz-Test.
- Die Adressen in der Lizenz-Vorlage werden maskiert, und der Modulname in der
  zurückgespiegelten Adresse kommt aus der eigenen Konstante statt aus der Anfrage.
  Beides war durch Contao bereits entschärft (`Input::get()` kodiert, `getReferer()`
  baut über den Router) – die Vorlage soll sich aber nicht darauf verlassen müssen.

### Hinzugefügt

- Fuzz-Test für die Signaturprüfung: hunderte veränderte Fassungen eines gültigen
  Tokens (gekippte Zeichen, getauschte Teile, abgeschnitten, angehängt, fremd
  signiert) müssen alle durchfallen, Zufallseingaben dürfen nie eine Ausnahme
  auslösen, und unbekannte Payload-Felder müssen toleriert werden. Fester Startwert,
  damit ein Fehlschlag reproduzierbar bleibt; für breitere Durchgänge über
  `AI_TAG_FUZZ_SEED` überschreibbar (hier mit zwölf Startwerten gefahren).
- Das Token-Format wird jetzt streng geprüft: genau zwei base64url-Teile mit einem
  Punkt dazwischen. `base64_decode()` überspringt Leerraum auch im strikten Modus –
  ein Token mit eingestreuten Leerzeichen wäre inhaltlich dasselbe, ist aber keines,
  das der Server ausgestellt hat. Umgebender Leerraum wird weiterhin abgeschnitten.
- Test, dass ein kaputtes Token weder kennzeichnet noch die Bildauslieferung
  beeinträchtigt.
- `SECURITY.md` benennt jetzt, was ein gestohlenes `instance_secret` erlaubt (Sitzung
  im Stripe-Kundenportal für diese Domain) und warum das Bundle die Dateirechte nicht
  selbst verengt.

## [1.0.1] - 2026-08-17

### Behoben

- Die Lizenz-Seite im Backend brach beim Aufruf mit *Too few arguments to function …
  {closure}()* ab. Ursache: Contaos `Template::__get()` **ruft** jedes aufrufbare Objekt
  beim Lesen sofort auf – der Vorlage war eine Closure für die Übersetzungen übergeben
  worden, die dadurch ohne Argumente ausgeführt wurde. Die Vorlage bekommt jetzt
  ausschließlich fertige Zeichenketten (`Backend\LicenseLabels`), inklusive Grund und
  Resttagen. Das Frontend und die Kennzeichnung waren nie betroffen, nur diese eine
  Backend-Seite.
- Die Backend-Vorlage hat jetzt Tests: einer führt sie in allen sechs Zuständen
  wirklich aus (nicht lizenzpflichtig, keine Lizenz, Testphase, bezahlt, intern,
  Karenz) und prüft die angebotenen Schaltflächen, ein zweiter gleicht die von der
  Vorlage gelesenen Textschlüssel gegen die gelieferten ab. Der Stellvertreter im Test
  hat dieselben Zugriffsregeln wie Contaos Template, damit derselbe Fehler dort
  auffällt und nicht erst auf einer Installation.

## [1.0.0] - 2026-08-17

Erste öffentliche Fassung. Gegenüber 0.1.0 sind Erkennung, Lesbarkeits-Ampel,
Nachweis-Export und die Lizenzierung dazugekommen; die **Lizenzprüfung ist in dieser
Fassung aktiv**. Ohne gültige Lizenz wird die Kennzeichnung nicht in die Bilder gebrannt
– die Website läuft unverändert weiter, und Dateiverwaltung wie Vorschaufeld sagen
ausdrücklich, dass gerade nichts eingebrannt wird.

Geprüft gegen Contao 5.7 (Laufzeit) und Contao 5.3 (statische Analyse und aufgelöster
Abhängigkeitssatz), 126 Tests, CI auf PHP 8.1 (lowest und highest) sowie 8.4. Noch nicht
erprobt: der Backend-Klickweg der Lizenzseite gegen einen laufenden Lizenzserver, der
Imagick-Pfad und der Backend-Klickweg auf einer echten 5.3-Instanz.

### Hinzugefügt

- `SECURITY.md`: Meldeweg für Sicherheitslücken, unterstützte Fassungen,
  Sicherheitsmodell, Vertrauensgrenzen und Empfehlungen für den Betrieb.
- Lizenzierung gegen `https://license.netzhirsch.de`: kurzlebige, mit Ed25519 signierte
  Tokens, offline geprüft gegen den einkompilierten Public Key (Signatur, Produkt,
  Domain, Ablauf, High-Water-Mark gegen Uhr-Manipulation), Erneuerung über einen
  stündlichen Cron-Job mit 6-Stunden-Drosselung, drei Tage Karenz und Widerruf als
  Kill-Switch. Lizenzpflichtig ist allein das Einbrennen; Markieren, Protokoll,
  Nachweis-Export und Textalternative bleiben immer verfügbar. Neues Backend-Modul
  *System → Lizenz KI-Kennzeichnung* mit zustandsabhängigen Schaltflächen (Testphase,
  Abonnieren, Abo verwalten, aktualisieren) sowie
  `netzhirsch:ai-tag:license status|renew` für den Betrieb.
- Ohne aktive Lizenz weist das Backend deutlich darauf hin: Fehlermeldung beim Setzen
  der Kennzeichnung, entsprechender Hinweis im Vorschaufeld. Eine stillschweigend
  fehlende Kennzeichnung wäre ein rechtliches Risiko für den Betreiber.

- Erkennung beim Hinzufügen von Dateien: liest IPTC/XMP und erkennt, ob eine Datei
  sich selbst als KI-generiert ausweist (`Iptc4xmpExt:DigitalSourceType`) oder ob
  Metadaten auf einen Generator hindeuten. Standard `suggest` setzt nichts, sondern
  weist die Redaktion darauf hin; `auto` setzt die Kennzeichnung bei einer echten
  Erklärung. Angebunden an `DbafsChangeEvent`, damit jeder Weg in die Dateiverwaltung
  erfasst ist – auf Contao 5.3 über den `postUpload`-Hook plus Nachprüfung beim Öffnen.
- Nachweis-Export als CSV im Protokoll-Modul, wahlweise als vollständiges Protokoll
  oder als Stichtag (`as_of`), auf Wunsch ohne Benutzernamen (`anonymous`). Geprüft
  werden Modulberechtigung und Anfrage-Token; die Ausgabe wird gestreamt, Formeln in
  Zellen werden neutralisiert und Zeiten in der Zeitzone der Installation ausgegeben.
- Lesbarkeits-Ampel in der Dateibearbeitung: zeigt je konfigurierter Bildgröße, ob das
  Label dort lesbar hineinpasst, gerechnet mit Contaos `ResizeCalculator`.

- Konfiguration für das Aussehen der Kennzeichnung: `style` (`box`, `outline`, `plain`),
  `text_color`, `box_color`, `corner_radius` (runde Ecken bis zur Pillenform),
  `padding_ratio`, `margin_ratio`, `uppercase` und `max_font_size`.
- Reichweite steuerbar über `min_width`, `min_height` und `excluded_paths`.
- Die barrierefreie Textfassung ist über `hint_placement` (`alt`, `caption`, `both`,
  `none`) und `hint_separator` platzierbar; dazu die Twig-Funktion
  `netzhirsch_ai_tag_hint_config()`.
- `intermediate_quality` konfigurierbar.

- Gegenüberstellung beider Fassungen in der Dateibearbeitung, sobald die
  Kennzeichnung gesetzt ist – *Ohne Kennzeichnung* neben *Mit Kennzeichnung*.
- `tag_backend_images`, um Backend-Bilder wieder mitzukennzeichnen.

### Behoben

- Das Lizenz-Gate saß im `AiTagResolver` und schaltete damit auch die barrierefreie
  Textalternative im Markup ab – entgegen der zugesagten Aufteilung. Geprüft wird jetzt
  ausschließlich im `AiTagResizer`, also genau dort, wo eingebrannt wird; ein Test hält
  beide Fälle fest.
- Aus den Antworten des Lizenzservers wird nur noch eine Weiterleitung auf eine von
  Stripe gehostete Domain gefolgt (vorher jede `https`-Adresse). Am anderen Ende der
  Weiterleitung sitzt ein angemeldeter Administrator; ein kompromittierter oder
  untergeschobener Serverantwort-Pfad hätte auf eine Phishing-Seite führen können.
- In Aufrufen ohne Request (Konsole, Cron) ist die Domainbindung ohne
  `license_backend_url` nicht prüfbar. Der Lizenzzustand weist das jetzt als
  `domain_verified` aus und `netzhirsch:ai-tag:license status` sagt es ausdrücklich.
- Unmaskierte `&` in den Export-Übersetzungen: die XLIFF-Dateien waren damit kein
  gültiges XML, Symfonys Loader hätte beim ersten Zugriff auf eine Übersetzung des
  Bundles abgebrochen.
- Die CI lief ohne das Secret `COMPOSER_GITHUB_TOKEN` grundsätzlich rot, weil die
  private Dev-Abhängigkeit `netzhirsch/contao-mcp-bundle` nicht installierbar war.
  Ohne Token entfällt sie jetzt samt Repository-Eintrag, `src/Mcp` und `tests/Mcp`
  werden übersprungen (eigene PHPStan- und Rector-Konfiguration, PHPUnit-Gruppe
  `mcp`) und der Lauf meldet als Warnung, was ungeprüft blieb.
- Dev-Abhängigkeit auf `netzhirsch/contao-mcp-bundle: ^1.0` angehoben: die
  0.8-Reihe ist aus dem Repository verschwunden. Geprüft gegen v1.2.0, die
  genutzte Erweiterungs-API ist dort laut EXTENDING.md eingefroren.
- Backend-Bilder wurden mitgekennzeichnet, weil die Dateiverwaltung durch dieselbe
  Bildpipeline läuft – schon das Thumbnail in der Dateiliste trug das Label. Im
  Backend-Scope wird jetzt nicht mehr gekennzeichnet; die erzwungene Fassung der
  Vorschau trifft dieselbe Cache-Datei wie das Frontend, es entsteht kein
  zusätzliches Bild.
- Ohne Obergrenze wurde die Schrift auf großen Bildern absurd groß (90px bei 3000px
  Breite). `max_font_size` deckelt sie, Standard 48.
- Jede Gestaltungseinstellung fließt als Fingerabdruck in den Cache-Schlüssel ein –
  ohne das behielten bereits erzeugte Bilder nach einer Design-Änderung ihr altes
  Aussehen.

## [0.1.0] - 2026-08-12

Erste Fassung. Funktional vollständig und gegen Contao 5.7 (Laufzeit) sowie Contao 5.3
(statische Analyse, aufgelöster Abhängigkeitssatz) geprüft, aber noch nicht im
Kundeneinsatz erprobt: der Backend-Klickweg auf einer echten 5.3-Instanz und der
Imagick-Pfad stehen aus.

### Geändert

- Unterstützt **Contao 5.3 (LTS) bis 5.7+** und **PHP 8.1+** statt nur 5.7/PHP 8.3.
  Sämtliche genutzten APIs (`contao.image.resizer`, `contao.image.metadata`,
  `PageFinder`, `AbstractDataContainerVoter`, `AsCronJob`, `component/_figure.html.twig`
  samt Twig-Hierarchie) existieren in 5.3 unverändert – ohne Kompatibilitätsschicht und
  ohne versionsabhängige Codepfade. Dafür entfielen `readonly class` (PHP 8.2) und
  typisierte Klassenkonstanten (PHP 8.3); Rector, PHPStan (`phpVersion: 80100`),
  `config.platform.php` und die CI-Matrix sind auf den 8.1-Boden gestellt.
- `contao/test-case` entfernt: die Tests nutzen ausschließlich PHPUnit, und die
  5.3-Reihe des Pakets pinnt `contao/core-bundle` auf exakte Patchversionen.

### Hinzugefügt

- Markierung KI-generierter Bilder in der Dateiverwaltung (`tl_files`), mit
  Ordner-Vererbung: der nächstliegende markierte Eintrag gewinnt.
- Eingebrannte Kennzeichnung in jeder von Contao erzeugten Bildgröße über einen
  Decorator auf `contao.image.resizer`; Sprache, Wortlaut und Position werden beim
  Aufbau des `<picture>`-Elements eingefroren und überleben den Deferred-Pfad.
- Sprachsensitiver Wortlaut: Startpunkt der Website (`tl_page`) mit gesetzlicher
  Standardformulierung als Fallback (de/en), pro Datei überschreibbar.
- Automatische Position anhand des wichtigen Bildbereichs sowie automatische
  Kontrastwahl für Schrift und Fläche.
- Lesbarkeitsgrenze: passt das Label nicht lesbar ins Bild, wird es weggelassen und die
  Redaktion beim Markieren darauf hingewiesen.
- Barrierefreie Textalternative über eine Ergänzung des `alt`-Textes in
  `component/_figure.html.twig` sowie die Twig-Funktion `netzhirsch_ai_tag_hint()`.
  Die Komponente überschreibt `figure_component` und wird per `{% use %}` eingebunden –
  `{% extends %}` ist dort nicht möglich (Twig-Trait), und ein `media`-Override würde
  beim direkten Rendern das umgebende `<figure>` verlieren.
- Nachweisprotokoll `tl_netzhirsch_ai_tag_log` mit schreibgeschütztem Backend-Modul in
  der Gruppe *System*, gespiegelt ins Contao-Systemprotokoll (`tl_log`, Aktion *FILES*)
  über den Monolog-Kanal `contao`.
- Aufbewahrungsfrist für das Protokoll (`log_retention_days`, Standard 1095 Tage),
  durchgesetzt von einem täglichen Cron-Job; `0` bewahrt unbegrenzt auf.
- Eigenes Recht `netzhirsch_ai_tagp` mit CRUD-Voter für `tl_files` und Schutz des
  Protokolls gegen nachträgliche Änderungen.
- Konfiguration für Schriftdatei, Mindest- und Relativgröße, maximale Label-Fläche und
  Deckkraft.
- Optionale MCP-Werkzeuge `netzhirsch_ai_tag_get`, `netzhirsch_ai_tag_list` und
  `netzhirsch_ai_tag_set` für `netzhirsch/contao-mcp-bundle`. Registrierung nur, wenn
  das MCP-Bundle installiert ist; Freigabe bleibt beim Betreiber
  (`extension_tools_enabled`). Entfernen einer Kennzeichnung erfordert
  `confirm_destructive=true`, Schreibzugriffe prüfen Backend-Parität per `ensureCan()`
  und werden auf die MCP-Identität attribuiert.
