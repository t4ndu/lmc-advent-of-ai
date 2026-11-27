# LMC Advent of AI

Adventskalender mit einem kleinen KI-Rätsel pro Arbeitstag und einem großen an Heiligabend. Gespielt wird mit eigenem Konto, die Punkte landen in einer Rangliste. Seite und Rätsel gibt es auf Deutsch und Englisch (Umschalter oben rechts).

`public/` ist das Web-Verzeichnis (eine HTML-Seite, ein PHP-Skript). `private/` enthält Konfiguration, Rätsel und die SQLite-Datenbank und liegt bewusst daneben, damit nichts davon abrufbar ist. Es gibt keinen Build-Schritt.

## Regeln

- Konto nur mit einer E-Mail-Adresse der erlaubten Domain (`emailDomains` in `private/config.php`). Zur Bestätigung geht ein Code per Mail raus. Gespeichert wird nur ein Fingerabdruck der Adresse.
- Ein Türchen öffnet am jeweiligen Tag um 7 Uhr – und erst, wenn alle früheren gelöst oder aufgegeben sind.
- Die Zeit läuft ab dem Öffnen. 100 Punkte plus bis zu 100 Tempo-Bonus (fällt in 10 Minuten auf 0), minus 10 je Fehlversuch und 15 je Hinweis, mindestens 20. Aufgeben bringt 0 Punkte und zeigt die Auflösung.
- Verstecktes Spiel: die Lok anklicken, die unten über die Seite fährt, oder `lok` tippen.
- Ab dem `purgeDate` in `private/config.php` (1. Februar 2027) löscht der erste Aufruf der Seite die Datenbank mit allen Konten und Spielständen.

## Ein Türchen anlegen oder ändern

Pro Türchen ein Ordner `private/puzzles/TT/`:

| Datei | Inhalt |
|---|---|
| `puzzle.json` | `title`, `answers` (akzeptierte Lösungen, deutsch und englisch), optional `topic`, `emoji`, `tools`, `hints`, `attachments`; unter `en` dieselben Angaben auf Englisch |
| `task.md` | Aufgabe (einfaches Markdown) |
| `solution.md` | Auflösung mit Learning, erscheint nach Lösen oder Aufgeben |
| `task.en.md`, `solution.en.md` | englische Fassung; fehlt sie, erscheint die deutsche |
| `reward.png` / `.jpg` | optional: Bild hinter dem Türchen, sonst das Emoji |
| Anhänge | die in `attachments` genannten Dateien |

Bei der Eingabe zählen nur Buchstaben und Ziffern, Groß-/Kleinschreibung ist egal.

## Lokal testen

Mit PHP 8 im Projektordner:

```
$env:AOAI_PREVIEW = "1"
php -S localhost:8080 -t public
```

Der eingebaute PHP-Server gilt als Testmodus: Der Anmeldecode wird angezeigt statt verschickt, und mit `AOAI_PREVIEW=1` sind alle Türchen offen und in beliebiger Reihenfolge wählbar. Auf dem Hosting ist beides nie aktiv.

## Veröffentlichen (cyon, lmc-advent-of-ai.de)

1. Das Projekt in ein eigenes Verzeichnis unter `public_html/` legen und das Web-Verzeichnis der Domain auf dessen Unterordner `public/` zeigen lassen. `private/` ist dann von außen nicht erreichbar.
2. PHP 8.0 oder neuer einstellen (benötigt `pdo_sqlite` und `mbstring`) und HTTPS erzwingen. Ohne HTTPS funktioniert die Anmeldung nicht.
3. `mailFrom` in `private/config.php` muss eine Adresse der Domain sein. Ein Konto mit der eigenen Adresse anlegen und prüfen, ob die Code-Mail ankommt.
4. Vor dem Start das Mail-Limit prüfen: cyon verschickt aus Skripten standardmäßig höchstens 100 Mails pro Stunde. Jede Registrierung braucht eine Mail.

Die Datenbank entsteht beim ersten Aufruf in `private/data/`. Diesen Ordner bei späteren Updates nie überschreiben oder löschen – darin liegen alle Konten und Spielstände.

## Veröffentlichen (Azure App Service)

Dieser Weg ist lokal getestet, auf Azure selbst noch nicht. Statt Code per Mail meldet hier Azure über Entra ID an; beim ersten Besuch wählt man nur noch einen Nickname.

1. Web-App anlegen: „Code“, PHP 8.3, Linux, genau eine Instanz. Das Repository als Ganzes deployen (landet in `/home/site/wwwroot`).
2. Startbefehl setzen (Konfiguration → Allgemeine Einstellungen):
   `cp /home/site/wwwroot/azure/nginx.conf /etc/nginx/sites-available/default && service nginx reload`
   Erst damit ist `public/` das Web-Verzeichnis. Prüfen: `https://<app>/private/config.php` muss „404“ liefern. Ohne diesen Schritt wären Lösungen und Datenbank von außen abrufbar.
3. Authentifizierung einschalten: Identitätsanbieter Microsoft, nur der eigene Mandant, „Authentifizierung erforderlich“.
4. App-Einstellungen setzen:
   - `AOAI_LOGIN=entra` – nie ohne Schritt 3, sonst könnte sich jeder als beliebige Person ausgeben.
   - `AOAI_DATA_DIR=/home/aoai-data` – die Datenbank liegt dann außerhalb des Deployments und übersteht jedes Update.
5. Testen: Seite öffnen, Nickname wählen, mit einem zweiten Konto dasselbe. Meldet die Seite dabei „Serverfehler“ und steht im Log `database is locked`, verträgt sich SQLite nicht mit dem Netzlaufwerk `/home`.
