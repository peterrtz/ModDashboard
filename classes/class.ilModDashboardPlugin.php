<?php

// SPDX-FileCopyrightText: 2026 Peter Reichartz
// SPDX-License-Identifier: GPL-3.0-only

declare(strict_types=1);

/**
 * Willkommensbereich für das Dashboard (UserInterfaceHook).
 * Hier: Einstellungen (ilSetting-Modul "moddash") und gemeinsame Helfer.
 * Die Darstellung steckt in ilModDashboardUIHookGUI, die Pflege in ilModDashboardConfigGUI.
 */
class ilModDashboardPlugin extends ilUserInterfaceHookPlugin
{
    /** Mitgelieferte Icons (Phosphor, regular), die für eigene Links wählbar sind */
    public const LINK_ICONS = [
        'arrow-square-out', 'book-open-text', 'books', 'calendar-check', 'calendar-dots', 'certificate',
        'chats-circle', 'compass', 'first-aid-kit', 'folder-open', 'graduation-cap', 'heartbeat',
        'house', 'lifebuoy', 'question', 'users-three',
        'chalkboard-teacher', 'clipboard-text', 'envelope-simple', 'exam', 'file-text', 'link',
        'newspaper', 'notebook', 'phone', 'video-camera',
    ];
    public const MAX_CUSTOM_LINKS = 4;

    /** Vollständige Phosphor-Bibliothek (Stil regular); nur nutzbar, wenn in der Konfiguration freigegeben */
    public const PHOSPHOR_DIR = 'icons-phosphor';
    public const PHOSPHOR_URL = 'https://phosphoricons.com';

    /** Objekttypen, die für „Weitermachen“ wählbar sind (nur mit Lernfortschritt sinnvoll) */
    public const RESUME_TYPE_CANDIDATES = ['lm', 'htlm', 'sahs', 'cmix', 'lti', 'lso', 'exc', 'tst', 'svy', 'iass', 'file', 'wiki', 'mcst'];

    /** Persönliche Leiste: höchstens so viele eigene Links je Nutzer; Ablage in usr_pref */
    public const MAX_PERSONAL_LINKS = 4;
    public const PERSONAL_PREF = 'moddash_personal';

    /**
     * Mitgelieferte besondere Tage: "d" + Monat + Tag, Name in der Sprachdatei (day_dMMTT).
     * Nur feste Termine; bewegliche trägt die Administration als eigene Tage mit Jahr ein.
     */
    public const SPECIAL_DAYS = [
        'd0124', 'd0127', 'd0211', 'd0221', 'd0308', 'd0321', 'd0407', 'd0422',
        'd0423', 'd0428', 'd0503', 'd0509', 'd0512', 'd0523', 'd0605', 'd0614',
        'd0620', 'd0812', 'd0908', 'd0917', 'd0920', 'd0921', 'd1003', 'd1005',
        'd1010', 'd1116', 'd1120', 'd1125', 'd1203', 'd1205', 'd1210',
    ];
    public const MAX_DAY_TEXT = 120;
    /** Höchstens so viele Hinweise am selben Tag, eigene zuerst */
    private const MAX_DAYS_SHOWN = 3;

    /** Eigene Farben (nur #RRGGBB); weitere Töne werden daraus abgeleitet */
    public const COLOR_DEFAULTS = [
        'base' => '#4C6586',    // Kopfbereich, Verlauf wird abgedunkelt
        'accent' => '#3A5677',  // Buttons und Fortschritt
        'urgent' => '#F2C14E',  // Kante bei Fristen unter 48 Stunden
        'soft' => '#EEF2F6',    // Hintergrund „Weitermachen“
    ];

    /**
     * Eigene Icon-Bibliothek: SVG-Dateien in diesem Unterordner ergänzen die mitgelieferten Icons
     * oder ersetzen sie bei gleichem Namen. Alles wird lokal ausgeliefert (inline), es entsteht
     * keine Verbindung zu einem Icon-Dienst.
     */
    public const CUSTOM_ICON_DIR = 'icons-custom';
    private const ICON_NAME = '/^[a-z0-9][a-z0-9-]{0,63}$/D';
    private const ICON_MAX_BYTES = 32768;
    private const SVG_NS = 'http://www.w3.org/2000/svg';
    private const SVG_VALUE = '/^[#a-zA-Z0-9\s.,()%+\-]*$/D';
    private const SVG_MAX_DEPTH = 8;
    private const SVG_ELEMENTS = ['g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect'];
    private const SVG_ATTRIBUTES = [
        'viewBox', 'width', 'height', 'd', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'stroke',
        'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-opacity', 'opacity',
        'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'transform',
    ];

    /** @var array<string,string> */
    private array $svg_cache = [];
    /** @var array<string,list<string>> */
    private array $icon_cache = [];

    private const DEFAULTS = [
        'address' => 'du',                                   // du | sie
        'roles' => [],                                       // globale Rollen; leer (und keine lokalen) = alle
        'local_roles' => [],                                 // lokale Rollen (obj_id), z. B. Kursmitglieder
        'hide_title' => true,                                // Seitentitel „Dashboard“ visuell ausblenden
        'colors' => ['mode' => 'design'] + self::COLOR_DEFAULTS, // design = Skin bzw. neutrale Standardwerte
        'sections' => ['recent', 'deadline', 'progress'],
        'quick' => ['calendar', 'progress', 'repository'],   // 'courses' ist optional
        'custom' => '',                                      // "Titel | URL | Icon" je Zeile
        'resume_types' => ['lm', 'lso', 'exc', 'tst', 'sahs'], // Weitermachen: nur diese Typen
        'resume_empty' => 'hint',                            // hint | hide, wenn nichts zum Weitermachen da ist
        'days_on' => false,                                  // Besondere Tage über dem Datum anzeigen
        'days' => self::SPECIAL_DAYS,                        // davon mitgelieferte Tage
        'days_custom' => '',                                 // "TT.MM.[JJJJ] | Text | URL" je Zeile
        'personal' => [],                                    // Persönliche Leiste: 'favourites', 'own'; leer = aus
        'icon_library' => false,                             // vollständige Phosphor-Bibliothek freigeben
    ];

    private ?ilSetting $settings_cache = null;

    public function conf(string $key): mixed
    {
        $raw = $this->settings()->get($key, null);
        $value = $raw === null ? null : json_decode($raw, true);
        if (is_array($value)) {
            $value = array_filter($value, 'is_scalar'); // Listen und Farben enthalten nur einfache Werte
        }
        // Fehlender, beschädigter oder im Typ abweichender Wert: Standard
        return $value !== null && gettype($value) === gettype(self::DEFAULTS[$key]) ? $value : self::DEFAULTS[$key];
    }

    public function setConf(string $key, mixed $value): void
    {
        $this->settings()->set($key, self::encode($value));
    }

    /** ILIAS schneidet Einstellungen ab 4000 Byte ab – der Wert wäre danach unlesbar. Vorher prüfen. */
    public static function fits(string $value): bool
    {
        return strlen(self::encode($value)) < 4000;
    }

    private static function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function isFormal(): bool
    {
        return $this->address() === 'sie';
    }

    /** @return 'du'|'sie' – auch wenn der gespeicherte Wert fehlt oder beschädigt ist */
    public function address(): string
    {
        return $this->conf('address') === 'sie' ? 'sie' : 'du';
    }

    /**
     * Gespeicherte Liste, beschränkt auf erlaubte Werte – ein beschädigter Eintrag kann das
     * Konfigurationsformular so nicht zum Absturz bringen.
     * @param list<string> $allowed
     * @return list<string>
     */
    public function confList(string $key, array $allowed): array
    {
        return array_values(array_intersect($allowed, array_map('strval', $this->conf($key))));
    }

    /** @return list<array{label:string,href:string,icon:string}> */
    public function customLinks(): array
    {
        $links = [];
        foreach ($this->parseCustom((string) $this->conf('custom')) as $line) {
            if ($line['valid']) {
                $links[] = $line;
            }
        }
        return array_slice($links, 0, self::MAX_CUSTOM_LINKS);
    }

    /** @return list<int> Zeilennummern mit ungültigem Inhalt */
    public function invalidCustomLines(string $text): array
    {
        $bad = [];
        foreach ($this->parseCustom($text) as $line) {
            if (!$line['valid']) {
                $bad[] = $line['no'];
            }
        }
        return $bad;
    }

    /**
     * Hinweise für den übergebenen Tag (Datum in der Zeitzone des Nutzers); leer, wenn abgeschaltet.
     * @return list<array{text:string,href:string}>
     */
    public function specialDays(DateTimeImmutable $day): array
    {
        if (!$this->conf('days_on')) {
            return [];
        }
        $out = [];
        foreach ($this->parseDays((string) $this->conf('days_custom')) as $line) {
            if ($line['valid'] && $line['md'] === $day->format('md') && in_array($line['year'], [0, (int) $day->format('Y')], true)) {
                $out[] = ['text' => $line['text'], 'href' => $line['href']];
            }
        }
        $key = 'd' . $day->format('md');
        if (in_array($key, $this->confList('days', self::SPECIAL_DAYS), true)) {
            $out[] = ['text' => sprintf($this->txt('day_today'), $this->txt('day_' . $key)), 'href' => ''];
        }
        return array_slice($out, 0, self::MAX_DAYS_SHOWN);
    }

    /** @return list<int> Zeilennummern mit ungültigem Inhalt */
    public function invalidDayLines(string $text): array
    {
        return array_column(array_filter($this->parseDays($text), fn(array $line): bool => !$line['valid']), 'no');
    }

    /**
     * Erlaubt nur relative Adressen und http(s). Mit $same_host zusätzlich nur die eigene Installation.
     * Schließt javascript:, data:, protokoll-relative ("//", "/\") und Steuerzeichen aus.
     */
    public static function isSafeUrl(string $url, bool $same_host = false): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }
        if (!isset($parts['scheme']) && !isset($parts['host'])) {
            return true;
        }
        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }
        if (!$same_host) {
            return isset($parts['host']);
        }
        $own = (string) parse_url(ILIAS_HTTP_PATH, PHP_URL_HOST);
        return isset($parts['host']) && strcasecmp($parts['host'], $own) === 0;
    }

    /**
     * Für eigene Links wählbare Icons: Standardauswahl, eigene Bibliothek und – falls freigegeben –
     * die vollständige Phosphor-Bibliothek. Mit $any auch dann, wenn sie (noch) nicht freigegeben ist –
     * so lässt sich die Freigabe im selben Speichervorgang mit einem Bibliotheks-Icon kombinieren.
     * @return list<string>
     */
    public function linkIcons(bool $any = false): array
    {
        $ck = $any ? 'any' : 'on';
        if (isset($this->icon_cache[$ck])) {
            return $this->icon_cache[$ck];
        }
        $names = self::LINK_ICONS;
        $dirs = [self::CUSTOM_ICON_DIR];
        if ($any || $this->conf('icon_library')) {
            $dirs[] = self::PHOSPHOR_DIR;
        }
        foreach ($dirs as $dir) {
            foreach (glob($this->getDirectory() . '/' . $dir . '/*.svg') ?: [] as $file) {
                $name = basename($file, '.svg');
                if (preg_match(self::ICON_NAME, $name)) {
                    $names[] = $name;
                }
            }
        }
        $names = array_values(array_unique($names));
        sort($names);
        return $this->icon_cache[$ck] = $names;
    }

    /** @return list<string> Standardauswahl plus eigene Bibliothek – für die Liste im Formular */
    public function listedIcons(): array
    {
        $names = self::LINK_ICONS;
        foreach (glob($this->getDirectory() . '/' . self::CUSTOM_ICON_DIR . '/*.svg') ?: [] as $file) {
            $name = basename($file, '.svg');
            if (preg_match(self::ICON_NAME, $name)) {
                $names[] = $name;
            }
        }
        $names = array_values(array_unique($names));
        sort($names);
        return $names;
    }

    public function hasPhosphorLibrary(): bool
    {
        return is_dir($this->getDirectory() . '/' . self::PHOSPHOR_DIR);
    }

    /**
     * Icon als neu aufgebautes Inline-SVG; eigene Bibliothek vor mitgelieferten Icons.
     * Nur Formelemente und Darstellungsattribute werden übernommen (kein Skript, keine
     * Event-Handler, keine Verweise nach außen). Ohne fill/stroke-Angabe erbt das Icon die Textfarbe.
     */
    public function svg(string $name, string $class): string
    {
        if (!preg_match(self::ICON_NAME, $name)) {
            return '';
        }
        $key = $name . '|' . $class;
        if (isset($this->svg_cache[$key])) {
            return $this->svg_cache[$key];
        }
        $svg = '';
        $dirs = [self::CUSTOM_ICON_DIR, 'icons'];
        if ($this->conf('icon_library')) {
            $dirs[] = self::PHOSPHOR_DIR;
        }
        foreach ($dirs as $dir) {
            $file = $this->getDirectory() . '/' . $dir . '/' . $name . '.svg';
            if (is_file($file) && filesize($file) <= self::ICON_MAX_BYTES) {
                $svg = self::cleanSvg((string) file_get_contents($file), $class);
                if ($svg !== '') {
                    break;
                }
            }
        }
        return $this->svg_cache[$key] = $svg;
    }

    /**
     * Baut das Icon aus der Datei neu auf, statt die Datei zu bereinigen: In die Ausgabe gelangt nur,
     * was hier ausdrücklich erzeugt wird – erlaubte Formelemente im SVG-Namensraum mit erlaubten
     * Attributen. Präfixe, fremde Namensräume, Text, CDATA, Kommentare und Entitäten haben keinen Weg hinein.
     */
    public static function cleanSvg(string $raw, string $class): string
    {
        $doc = new DOMDocument();
        if ($raw === '' || strlen($raw) > self::ICON_MAX_BYTES || !@$doc->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS)) {
            return '';
        }
        $root = $doc->documentElement;
        if ($root === null || !self::isPlainSvgElement($root) || $root->localName !== 'svg') {
            return '';
        }
        $out = new DOMDocument();
        $svg = $out->appendChild($out->createElementNS(self::SVG_NS, 'svg'));
        self::copySvg($root, $svg, $out, 0);
        if (!$svg->hasAttribute('fill') && !$svg->hasAttribute('stroke')) {
            $svg->setAttribute('fill', 'currentColor');
        }
        $svg->removeAttribute('width');
        $svg->removeAttribute('height');
        $svg->setAttribute('class', preg_replace('/[^A-Za-z0-9_ -]/', '', $class));
        $svg->setAttribute('aria-hidden', 'true');
        $svg->setAttribute('focusable', 'false');
        return (string) $out->saveXML($svg);
    }

    /** Element ohne Präfix, im SVG-Namensraum oder ohne Namensraum */
    private static function isPlainSvgElement(DOMElement $el): bool
    {
        return ($el->prefix === null || $el->prefix === '')
            && ($el->namespaceURI === null || $el->namespaceURI === '' || $el->namespaceURI === self::SVG_NS);
    }

    private static function copySvg(DOMElement $from, DOMElement $to, DOMDocument $out, int $depth): void
    {
        foreach ($from->attributes as $attr) {
            $name = $attr->nodeName === 'viewBox' ? 'viewBox' : $attr->nodeName;
            $value = (string) $attr->nodeValue;
            // Werte nur aus Zeichen, die Pfaddaten, Zahlen, Farbnamen, #hex und Transformationen brauchen:
            // kein Backslash, kein Anführungszeichen, kein ":" oder "/" – damit weder url() noch CSS-Escapes.
            if (in_array($name, self::SVG_ATTRIBUTES, true)
                && preg_match(self::SVG_VALUE, $value) === 1 && !str_contains(strtolower($value), 'url(')) {
                $to->setAttribute($name, $value);
            }
        }
        if ($depth >= self::SVG_MAX_DEPTH) {
            return;
        }
        foreach ($from->childNodes as $child) {
            if ($child instanceof DOMElement && self::isPlainSvgElement($child)
                && in_array($child->localName, self::SVG_ELEMENTS, true)) {
                self::copySvg($child, $to->appendChild($out->createElementNS(self::SVG_NS, $child->localName)), $out, $depth + 1);
            }
        }
    }

    /**
     * Maskiert Text für HTML (Inhalt und Attribute). Zusätzlich wird "{" neutralisiert, damit die
     * Template-Klasse von ILIAS Nutzertext wie "{PLATZHALTER}" weder ersetzt noch entfernt.
     */
    public static function esc(string $s): string
    {
        return str_replace('{', '&#123;', htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /**
     * Schreibende Kommandos nur als POST mit gültigem Sitzungs-Token (rtoken) und nicht leerem Formular.
     * ILIAS prüft das Token nur auf dem Weg über cmd=post; ein direkter Aufruf mit cmd=save käme sonst
     * ohne Token durch. Diese Prüfung gilt unabhängig vom Weg.
     */
    public static function isTrustedPost(): bool
    {
        global $DIC;
        $request = $DIC->http()->request();
        $body = $request->getParsedBody();
        if (strtoupper($request->getMethod()) !== 'POST' || !is_array($body) || $body === []) {
            return false;
        }
        $query = $DIC->http()->wrapper()->query();
        if (!$query->has(ilCtrlInterface::PARAM_CSRF_TOKEN)) {
            return false;
        }
        $sent = $query->retrieve(
            ilCtrlInterface::PARAM_CSRF_TOKEN,
            $DIC->refinery()->byTrying([$DIC->refinery()->kindlyTo()->string(), $DIC->refinery()->always('')])
        );
        return is_string($sent) && $sent !== '' && (new ilCtrlTokenRepository())->getToken()->verifyWith($sent);
    }

    /** @return list<int> alle konfigurierten Rollen (global und lokal); leer = für alle anzeigen */
    public function targetRoles(): array
    {
        return array_values(array_unique(array_merge(
            array_map('intval', (array) $this->conf('roles')),
            array_map('intval', (array) $this->conf('local_roles'))
        )));
    }

    /**
     * Lokale Rollen, deren Titel oder deren Kurs/Gruppe/Kategorie zum Suchbegriff passt.
     * Leerer Suchbegriff = alle (das Tag-Feld von ILIAS 10 filtert im Browser).
     * @return list<int>
     */
    public function searchLocalRoles(string $term, int $limit = 20): array
    {
        global $DIC;
        $db = $DIC->database();
        $like = '%' . $term . '%';
        $db->setLimit($limit, 0);
        $res = $db->query(
            'SELECT DISTINCT r.obj_id FROM object_data r ' .
            'JOIN rbac_fa fa ON fa.rol_id = r.obj_id AND fa.assign = ' . $db->quote('y', 'text') . ' ' .
            'JOIN object_reference ref ON ref.ref_id = fa.parent AND ref.deleted IS NULL ' .
            'JOIN object_data c ON c.obj_id = ref.obj_id ' .
            'WHERE r.type = ' . $db->quote('role', 'text') . ' AND fa.parent <> ' . $db->quote(ROLE_FOLDER_ID, 'integer') . ' ' .
            ($term === '' ? '' : 'AND (' . $db->like('r.title', 'text', $like) . ' OR ' . $db->like('c.title', 'text', $like) . ') ') .
            'ORDER BY r.obj_id DESC'
        );
        $ids = [];
        while ($row = $db->fetchAssoc($res)) {
            $ids[] = (int) $row['obj_id'];
        }
        return $ids;
    }

    /** Anzeigename einer lokalen Rolle: „Kursmitglied – Kurstitel [obj_id]“; '' wenn keine lokale Rolle */
    public function localRoleLabel(int $role_id): string
    {
        global $DIC;
        if ($role_id <= 0 || ilObject::_lookupType($role_id) !== 'role' || $DIC->rbac()->review()->isGlobalRole($role_id)) {
            return '';
        }
        $container = $DIC->rbac()->review()->getObjectOfRole($role_id);
        // Die Vorschlagsliste des Tag-Felds setzt den Text als HTML ein: Markup-Zeichen aus fremden Titeln ersetzen
        return self::plainLabel(ilObjRole::_getTranslation(ilObject::_lookupTitle($role_id))
            . ' – ' . ($container ? ilObject::_lookupTitle($container) : '?')) . ' [' . $role_id . ']';
    }

    /** Text ohne Zeichen, aus denen HTML-Elemente oder Template-Platzhalter entstehen könnten */
    public static function plainLabel(string $s): string
    {
        $s = preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s) ?? '';
        return str_replace(['<', '>', '{', '}'], ['‹', '›', '(', ')'], $s);
    }

    /**
     * Rollen-IDs aus den Tags des Formulars („… [123]“); nur existierende lokale Rollen.
     * @param array<mixed> $tags
     * @return list<int>
     */
    public function localRoleIds(array $tags): array
    {
        $ids = [];
        foreach ($tags as $tag) {
            $tag = html_entity_decode(rawurldecode((string) $tag), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/\[(\d+)\]\s*$/', $tag, $m) && $this->localRoleLabel((int) $m[1]) !== '') {
                $ids[] = (int) $m[1];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Farbwerte aus dem Formular (ILIAS\Data\Color oder Text) als #RRGGBB.
     * @param array<string,mixed> $values
     * @return array<string,string>
     */
    public static function normalizeColors(array $values): array
    {
        $out = [];
        foreach (array_keys(self::COLOR_DEFAULTS) as $k) {
            $v = $values[$k] ?? '';
            $out[$k] = strtoupper(is_object($v) && method_exists($v, 'asHex') ? (string) $v->asHex() : (string) $v);
        }
        return $out;
    }

    public static function isHexColor(mixed $v): bool
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/D', $v) === 1;
    }

    /** Kontrastverhältnis nach WCAG 2.x */
    public static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static function (string $p): float {
                $v = hexdec($p) / 255;
                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$l1, $l2] = [$lum($a), $lum($b)];
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /** Farbe mit Schwarz (amount > 0) mischen */
    public static function shade(string $hex, float $amount): string
    {
        return '#' . implode('', array_map(
            static fn(string $p): string => sprintf('%02X', (int) round(hexdec($p) * (1 - $amount))),
            str_split(substr($hex, 1), 2)
        ));
    }

    /**
     * Prüft eigene Farben auf Format und Lesbarkeit (WCAG AA, 4,5:1).
     * @param array<string,mixed> $c
     * @return list<string> Sprachvariablen der Probleme
     */
    public static function colorProblems(array $c): array
    {
        foreach (array_keys(self::COLOR_DEFAULTS) as $k) {
            if (!self::isHexColor($c[$k] ?? null)) {
                return ['cfg_color_invalid'];
            }
        }
        $p = [];
        if (self::contrast('#FFFFFF', $c['base']) < 4.5) {
            $p[] = 'cfg_color_low_base';
        }
        if (self::contrast('#FFFFFF', $c['accent']) < 4.5) {
            $p[] = 'cfg_color_low_accent';
        }
        if (self::contrast('#161616', $c['soft']) < 4.5) {
            $p[] = 'cfg_color_low_soft';
        }
        return $p;
    }

    /**
     * Custom Properties für das style-Attribut des Willkommensbereichs, '' im Modus „Aus dem Design“.
     * Nur geprüfte #RRGGBB-Werte – keine freie CSS-Eingabe, daher keine Möglichkeit, Code einzuschleusen.
     */
    public function colorStyle(): string
    {
        $c = (array) $this->conf('colors');
        if (($c['mode'] ?? 'design') !== 'custom' || self::colorProblems($c) !== []) {
            return '';
        }
        $vars = [
            'hero-1' => $c['base'], 'hero-2' => self::shade($c['base'], 0.3), 'hero-3' => self::shade($c['base'], 0.52),
            'accent' => $c['accent'], 'accent-dark' => self::shade($c['accent'], 0.25),
            'urgent' => $c['urgent'], 'soft' => $c['soft'], 'track' => self::shade($c['soft'], 0.2),
        ];
        return implode(';', array_map(fn($k, $v) => '--mdash-' . $k . ':' . strtoupper($v), array_keys($vars), $vars));
    }

    /**
     * Für „Weitermachen“ wählbare Typen dieser Installation (mit Lernfortschritt), Schlüssel = Typ.
     * @return array<string,string>
     */
    public function resumeTypeOptions(): array
    {
        global $DIC;
        $def = $DIC['objDefinition'];
        $out = [];
        foreach (self::RESUME_TYPE_CANDIDATES as $type) {
            if ($def->getClassName($type) !== '' && ilObjectLP::isSupportedObjectType($type)) {
                $out[$type] = $DIC->language()->txt('obj_' . $type);
            }
        }
        return $out;
    }

    /**
     * Nur Objekte aus dem Magazin dürfen verlinkt werden – keine Knoten der Administration und keine
     * Systemobjekte, auch wenn ein gespeicherter Eintrag (z. B. nach einem Datenbankfehler) darauf zeigt.
     */
    public static function isLinkableType(string $type): bool
    {
        global $DIC;
        $def = $DIC['objDefinition'];
        return $type !== '' && $def->getClassName($type) !== ''
            && !$def->isAdministrationObject($type) && !$def->isSystemObject($type)
            && !in_array($type, ['root', 'adm', 'rolf', 'usrf', 'objf', 'recf', 'mail', 'itgr'], true);
    }

    /** Lesbarer Typname; Plugin-Typen über ihre eigene Sprachdatei, fehlt sie: „Objekt“ */
    public static function typeName(string $type): string
    {
        global $DIC;
        $tname = $DIC['component.repository']->hasPluginId($type)
            ? ilObjectPlugin::lookupTxtById($type, 'obj_' . $type)
            : $DIC->language()->txt('obj_' . $type);
        return str_starts_with($tname, '-') && str_ends_with($tname, '-') ? $DIC->language()->txt('object') : $tname;
    }

    /** @return list<string> 'favourites' und/oder 'own', soweit freigegeben und verfügbar */
    public function personalParts(): array
    {
        $parts = array_values(array_intersect(['favourites', 'own'], (array) $this->conf('personal')));
        if (in_array('favourites', $parts, true) && !(new ilFavouritesManager())->isGloballyActivated()) {
            $parts = array_values(array_diff($parts, ['favourites']));
        }
        return $parts;
    }

    /**
     * Persönliche Einstellungen des Nutzers (usr_pref). Standard: alles an, was freigegeben ist.
     * @return array{fav:bool,own:bool,links:list<int>}
     */
    public function personalPrefs(ilObjUser $user): array
    {
        $raw = json_decode((string) $user->getPref(self::PERSONAL_PREF), true);
        $raw = is_array($raw) ? $raw : [];
        return [
            'fav' => (bool) ($raw['fav'] ?? true),
            'own' => (bool) ($raw['own'] ?? true),
            'links' => array_slice(array_values(array_filter(array_map('intval', (array) ($raw['links'] ?? [])), fn(int $r) => $r > 0)), 0, self::MAX_PERSONAL_LINKS),
        ];
    }

    /** @param array{fav:bool,own:bool,links:list<int>} $prefs */
    public function setPersonalPrefs(ilObjUser $user, array $prefs): void
    {
        $user->writePref(self::PERSONAL_PREF, (string) json_encode([
            'fav' => (bool) $prefs['fav'],
            'own' => (bool) $prefs['own'],
            'links' => array_slice(array_values(array_unique(array_map('intval', $prefs['links']))), 0, self::MAX_PERSONAL_LINKS),
        ]));
    }

    protected function afterUninstall(): void
    {
        global $DIC;
        $this->settings()->deleteAll();
        $DIC->database()->manipulateF('DELETE FROM usr_pref WHERE keyword = %s', ['text'], [self::PERSONAL_PREF]);
    }

    /** @return list<array{no:int,label:string,href:string,icon:string,valid:bool}> */
    private function parseCustom(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = array_map('trim', explode('|', $line));
            $icon = $p[2] ?? '';
            // Gültig ist jedes vorhandene Icon; angezeigt wird es nur, wenn es aktuell verfügbar ist
            $known = in_array($icon, $this->linkIcons(true), true);
            $out[] = [
                'no' => $i + 1,
                'label' => $p[0],
                'href' => $p[1] ?? '',
                'icon' => in_array($icon, $this->linkIcons(), true) ? $icon : 'arrow-square-out',
                'valid' => $p[0] !== '' && self::isSafeUrl($p[1] ?? '') && ($icon === '' || $known),
            ];
        }
        return $out;
    }

    /**
     * Eigene Tage: "TT.MM. | Text" jedes Jahr, "TT.MM.JJJJ | Text" einmalig, Adresse als dritter Teil optional.
     * @return list<array{no:int,md:string,year:int,text:string,href:string,valid:bool}>
     */
    private function parseDays(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = array_map('trim', explode('|', $line));
            [$label, $href] = [$p[1] ?? '', $p[2] ?? ''];
            $is_date = preg_match('/^(\d{1,2})\.(\d{1,2})\.([1-9]\d{3})?$/D', $p[0], $m) === 1;
            [$d, $mon, $year] = $is_date ? [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)] : [0, 0, 0];
            $out[] = [
                'no' => $i + 1,
                'md' => sprintf('%02d%02d', $mon, $d),
                'year' => $year,
                'text' => $label,
                'href' => $href,
                // Ohne Jahr gilt ein Schaltjahr als Maßstab, damit der 29.02. möglich ist
                'valid' => $is_date && checkdate($mon, $d, $year ?: 2000) && count($p) <= 3
                    && $label !== '' && mb_strlen($label) <= self::MAX_DAY_TEXT
                    && ($href === '' || self::isSafeUrl($href)),
            ];
        }
        return $out;
    }

    private function settings(): ilSetting
    {
        return $this->settings_cache ??= new ilSetting('moddash');
    }
}
