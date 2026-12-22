# Changelog

## 1.4.0-alpha.1 (ILIAS 12) – 2026-12-22

- **Besondere Tage** (optional, Standard aus): kurzer Hinweis über Tag und Datum, z. B. „Heute ist
  Weltkindertag“. 31 mitgelieferte Tage (Deutsch/Englisch), einzeln abwählbar; eigene Tage jährlich
  oder einmalig, auf Wunsch mit Link.
- **Sicherheit – direkter Aufruf von Icon-Dateien:** SVG-Dateien aus `icons-custom/` ließen sich über
  ihre Adresse unbereinigt abrufen; ein Skript in einer präparierten Datei wäre dort im Namen der
  ILIAS-Adresse gelaufen. Voraussetzung: Die Administration hat eine solche Datei selbst abgelegt.
  Eine `.htaccess` gibt jetzt nur noch das Stylesheet frei; **nginx braucht eine eigene Regel** (README).
- **Behoben:** Ordner waren unter „Anpassen“ wählbar, erschienen aber nie in der persönlichen Leiste.
- **Behoben:** Eigene Links mit Buchstaben wie „Å“ oder „х“ wurden mitten im Titel in zwei Zeilen zerlegt.
- Eigene Links und eigene Tage: zu lange Texte werden mit Meldung abgelehnt. ILIAS schneidet
  Einstellungen ab 4.000 Zeichen ab, danach wären sie verloren.
- Robuster: auch verschachtelte beschädigte Einstellungen fallen auf den Standard zurück.
- Update: `php cli/setup.php build`, danach „Aktualisieren“ und „Sprachen neu laden“.

## 1.3.1-alpha.1 (ILIAS 12) – 2026-12-03

Sicherheitsupdate. Allen Installationen mit 1.3.0 wird das Update empfohlen.

- **Behoben – Skript-Einschleusung über Titel:** Objekt-, Kurs- und Rollentitel gingen unmaskiert in
  die Auswahlliste unter „Anpassen“, in die Rollenauswahl und in die Rollensuche der Konfiguration.
  Ein Titel mit HTML (über die Titelmaske nicht möglich, über Importe schon) wäre dort ausgeführt
  worden. Alle fremden Texte werden jetzt maskiert.
- **Behoben – Speichern ohne Sitzungs-Token:** Ein direkter Aufruf mit `cmd=save` wurde ohne Token
  angenommen; ein präparierter Link konnte die persönliche Leiste leeren oder die Konfiguration
  zurücksetzen (danach ließ sich das Konfigurationsformular nicht mehr öffnen). Speichern jetzt nur
  als POST mit Token und nicht leerem Formular; zusätzlich `ilCtrlSecurityInterface`.
- **Behoben – Icon-Bereinigung umgehbar:** Eine präparierte SVG-Datei in `icons-custom/` konnte Skript
  ausführen (Präfix am Wurzelelement plus CDATA) oder eine fremde Adresse laden (CSS-Escape für
  `url(`). Icons werden jetzt neu aufgebaut statt bereinigt; Attributwerte nur aus erlaubten Zeichen.
- Konfiguration speichern und Rollensuche nur mit Schreibrecht auf „Plugins“ in der Administration.
- Robuster: beschädigte Einstellungen fallen auf den Standard zurück; manipulierte Formularwerte
  führen zu einer Meldung statt zu einer Fehlerseite; gespeichert werden nur Werte aus den Auswahllisten.
- Leiste und Auswahl unter „Anpassen“ verlinken nur noch Objekte aus dem Magazin, keine Knoten der
  Administration – auch dann nicht, wenn ein gespeicherter Eintrag darauf zeigt.
- Konfiguration ohne Schreibrecht: Hinweis „Nur Ansicht“ schon beim Öffnen.
- Titel mit geschweiften Klammern (`{…}`) werden unverändert angezeigt statt ersetzt oder entfernt.
- Fremde Adressen bei eigenen Links erhalten `rel="noopener noreferrer"`.
- „Anpassen“ lädt für die Auswahl nur noch die IDs der Kursinhalte, nicht alle Objektdaten.
- Konfiguration: fehlender Punkt nach der Icon-Liste bei „Eigene Links“ ergänzt.
- Update: `php cli/setup.php build` erforderlich, danach „Aktualisieren“ und „Sprachen neu laden“.

## 1.3.0-alpha.1 (ILIAS 12) – 2026-11-10

- **Weitermachen** nur noch für gewählte Objekttypen (Standard: Lernmodul, Lernsequenz, Übung, Test,
  SCORM) und nur mit aktivem Lernfortschritt. Dateien, Weblinks, Kurse oder Gruppen rücken nicht
  mehr als Ersatz nach; sie bleiben unter „Zuletzt angesehen“.
- Gibt es nichts zum Weitermachen: kurzer Hinweis (Standard) oder Kasten ausblenden – einstellbar.
- **Persönliche Leiste** (optional, in der Konfiguration freizugeben): Favoriten (alle) und bis zu vier
  eigene Links; jede Person richtet sie unter „Anpassen“ selbst ein oder schaltet sie ab.
  Gespeichert in den Nutzereinstellungen, keine eigenen Tabellen; Leserecht wird bei jeder Anzeige geprüft.
- **Icons:** zehn weitere in der Standardauswahl (u. a. `chalkboard-teacher`, `exam`, `video-camera`);
  vollständige Phosphor-Bibliothek (1.512 Icons, regular, MIT) im Plugin, per Konfiguration freizugeben.
- Handy-Ansicht: Kasten nur mit „Zuletzt angesehen“ entfällt; Leisten-Chips wischbar statt untereinander.
- Update: neue GUI-Klasse – `composer dump-autoload` und `php cli/setup.php build` erforderlich.

## 1.2.0-alpha.1 (ILIAS 12) – 2026-10-27

- Erste Vorabversion für ILIAS 12 (Branch `release_12`), Funktionsumfang wie 1.2.0 für ILIAS 11.
- Getestet auf ILIAS `trunk` („12.0_alpha“) mit PHP 8.4. Nicht für den Betrieb.

## 1.2.0 – 2026-10-27

- Eigene Branches je ILIAS-Version: `release_11`, `release_10`, Entwicklung in `trunk`.
- Keine funktionalen Änderungen gegenüber 1.1.0 für ILIAS 11.

## 1.1.0 – 2026-10-26

- Farben in der Konfiguration: „Aus dem Design übernehmen“ (Standard) oder eigene Farben per
  Farbwähler für Kopfbereich, Akzent, Frist-Markierung und Hintergrund „Weitermachen“.
  Dunklere Töne werden abgeleitet; zu geringer Kontrast (unter 4,5:1) wird beim Speichern abgelehnt.
  Ausgabe nur als geprüfte `#RRGGBB`-Werte in CSS-Variablen am Willkommensbereich.

## 1.0.0 – 2026-10-26

Erste öffentliche Version.

- Willkommensbereich mit Begrüßung nach Tageszeit, Datum und Einleitung (Du- oder Sie-Form)
- Nächste Frist aus den abgeleiteten Aufgaben, hervorgehoben unter 48 Stunden
- „Weitermachen“ nach Lernfortschritt (angefangen vor nicht begonnen), mit Fortschrittsbalken
- „Zuletzt angesehen“ (bis zu drei Einträge) und Wochenbilanz abgeschlossener Lerneinheiten
- Schnellzugriffe und bis zu vier eigene Links mit Icon
- Einschränkung auf mehrere globale und lokale Rollen; lokale Rollen per Suche mit Autovervollständigung
- Option „Seitentitel ausblenden“ (Standard an) für Skins mit eigenem Kopfbereich
- Folgt den Schaltern der Dashboard-Administration (Aufgaben, Lernfortschritt für Lernende,
  Meine Kurse, Kalender)
- Gestaltung über Custom Properties `--mdash-*`, neutrale Standardwerte
- Lizenz: GPL-3.0-only, wie ILIAS
- Eigene Icon-Bibliothek über `icons-custom/` (lokal, bereinigtes Inline-SVG)
