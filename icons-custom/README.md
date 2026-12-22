# Eigene Icons

SVG-Dateien in diesem Ordner ergänzen die mitgelieferten Phosphor-Icons oder ersetzen sie,
wenn der Dateiname gleich ist (z. B. `sun.svg`, `clock-countdown.svg`).

- Dateiname = Icon-Name: Kleinbuchstaben, Ziffern und Bindestrich, z. B. `fa-star.svg`
- höchstens 32 KB je Datei; eine Datei = ein Icon
- Das Plugin liefert die Icons inline aus dem eigenen Server aus. Es entsteht keine
  Verbindung zu Phosphor, Font Awesome oder einem anderen Dienst.
- Das Plugin gibt die Datei nicht unverändert aus, sondern baut das Icon daraus neu auf: Übernommen
  werden nur Formelemente (`path`, `circle`, `rect`, `g` …) ohne Präfix und Darstellungsattribute
  mit einfachen Werten (Ziffern, Buchstaben, `# . , ( ) % + -`). Skripte, Event-Handler, Links, Text,
  Kommentare, `url(…)` und Farbverläufe entfallen. Ohne `fill`/`stroke` übernimmt das Icon die Textfarbe.
- Direkt per Adresse sind die Dateien nicht abrufbar: Apache über die `.htaccess` des Plugins, nginx nur
  mit der Regel aus der README des Plugins (Abschnitt „Sicherheit“).
- Das Wurzelelement muss `<svg>` heißen (klein geschrieben, ohne Präfix); sonst wird die Datei ignoriert.

**Lizenz beachten:** Legen Sie die Lizenzdatei der verwendeten Icon-Bibliothek mit in diesen
Ordner (z. B. `LICENSE-fontawesome.txt`). Font Awesome Free (Icons) steht etwa unter
CC BY 4.0 und verlangt eine Namensnennung; Kommentare in den SVG-Dateien werden beim
Ausliefern entfernt, die Lizenzdatei hier bleibt maßgeblich.
