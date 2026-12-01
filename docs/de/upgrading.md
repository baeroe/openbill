# Aktualisieren

Mach zuerst eine [Datensicherung](/de/backup), dann:

```bash
docker compose pull
docker compose up -d
```

Mit der [Standalone-Compose-Datei](/de/setup#schnellstart-einfugen-und-starten) in Dockge oder Portainer: den Stack aktualisieren (Dockge: Update) bzw. das Image neu ziehen und neu deployen (Portainer).

Beim Start migriert openbill die Datenbank, spielt die mitgelieferten Templates der neuen Version ein und baut seine Caches neu. Die Daten in den Volumes bleiben. `docker compose restart` allein behält das alte Image.

- **Feste Version:** zuerst `OPENBILL_IMAGE` in `.env` ändern (z. B. `baeroe/openbill:0.2.0`) bzw. die Zeile `image:` der Standalone-Compose-Datei.
- **Compose-Datei:** Die Hinweise unten sagen, wann sich `docker-compose.yml` geändert hat (etwa neue MariaDB- oder Gotenberg-Versionen). Lade sie dann neu und übernimm deine eigenen Änderungen:
  `curl -fsSLO https://raw.githubusercontent.com/baeroe/openbill/main/docker-compose.yml`
  Mit der Standalone-Compose-Datei die neue [docker-compose.standalone.yml](https://github.com/baeroe/openbill/blob/main/docker-compose.standalone.yml) einfügen und deine Werte aus dem Block ganz oben übernehmen.
- **MariaDB:** Patch-Versionen aktualisieren sich beim Start selbst (`MARIADB_AUTO_UPGRADE`). Eine neue Hauptversion kommt nur mit einem Hinweis hier.
- **Zurück:** Migrationen werden nicht zurückgedreht. Spiel die Sicherung ein und halte die alte Version fest.

Alle Versionen und ihre Änderungen: https://github.com/baeroe/openbill/releases

## Hinweise je Version

<!-- nur absolute Links: jeder Abschnitt wird zu den Notizen des GitHub-Release (scripts/release-notes.sh) -->

### 0.7.0

- **E-Rechnung als Standard:** Neue Installationen starten Rechnungen und Stornos mit dem Prüfprofil `en16931` (E-Rechnung nach EN 16931); Angebote und Auftragsbestätigungen bleiben bei `basic`. Bestehende Installationen werden **nicht** umgestellt (eine Migration ändert nur eine Instanz ohne jedes Dokument). Ab 01.01.2027 müssen Unternehmen in Deutschland mit mehr als 800.000 € Vorjahresumsatz E-Rechnungen an andere Unternehmen ausstellen, ab 01.01.2028 alle (Kleinunternehmer ausgenommen): Prüfe das Profil von Rechnung und Storno unter Einstellungen → Dokumenttypen selbst. Solange eines davon auf `basic` steht, zeigt die Seite einen Hinweis. https://openbill.dev/de/e-invoice#mandatory
- **Mailtext:** Angebote, Auftragsbestätigungen, Rechnungen und Stornos haben einen Mail-Betreff und -Text (Liquid, reiner Text), mit Vorgaben je Dokumenttyp (Betreff und ein Textbaustein der neuen Art *E-Mail*) und mitgelieferten Texten auf Deutsch und Englisch. Wiederkehrende Vorlagen ersetzen darin ihre Platzhalter. `GET /api/documents/{id}/mail-preview` rendert ihn. Die Organisation hat eine Antwortadresse. Eine Migration legt die Spalten an; der Versand folgt in einem späteren Schritt. https://openbill.dev/de/documents#mailtext
- **`MAIL_FROM_ADDRESS`** hat keinen erfundenen Standardwert mehr: Ohne die Variable meldet openbill Mail als nicht eingerichtet.
- **Versand per E-Mail:** Abgeschlossene Dokumente lassen sich verschicken (REST `POST /api/documents/{id}/send`, MCP `send-document`), jede E-Mail steht in einem unveränderlichen E-Mail-Log mit `.eml`, Message-ID und der Antwort des Mailservers (`GET /api/mails`, MCP `list-mails`). Eine Migration legt die Tabelle `mails` an. https://openbill.dev/de/email
- **Queue-Worker:** Das Image betreibt jetzt `php artisan queue:work` neben dem Scheduler und nutzt `QUEUE_CONNECTION=database` (bisher `sync`). In der Compose-Datei ist nichts zu ändern; ein eigener PHP-Server braucht einen laufenden `php artisan queue:work`. https://openbill.dev/de/setup#e-mail
- **Neue Variablen** `MAIL_MAILER` (Standard `log`, sendet nichts), `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` in beiden Compose-Dateien und `.env.docker.example`. Übernimm sie in deine Compose-Datei, wenn du sie kopiert hast.
- **Neue Token-Fähigkeit `documents:send`:** Bestehende Tokens können nicht senden; gib einem Agenten einen neuen Token damit.
- **Senden in der App:** Der Editor eines Entwurfs hat den Abschnitt *E-Mail* (Betreff, Text, Textbausteine, gerendertes Ergebnis); abgeschlossene Dokumente haben **Senden** (Dialog mit Empfängern, Kopie an mich, Betreff, Text und Anhängen) und die Karte **Versand** mit jeder E-Mail, **Erneut senden** und der `.eml`. Einstellungen: Antwortadresse, Testmail und Mail-Status (Organisation), Mail-Vorgaben je Dokumenttyp, die Fähigkeit *Dokumente senden* für neue Tokens. https://openbill.dev/de/documents#dokument-editor
- **E-Mail-Log:** Die neue Seite **E-Mail-Log** in der Navigation listet jede E-Mail mit Filtern und Detail (Anhänge mit SHA-256, Message-ID, Antwort des Servers, Versuche, `.eml`, **Erneut senden**); die Übersicht zeigt fehlgeschlagene und hängende E-Mails und verlinkt ihren Eintrag. Die Demo-Daten enthalten eine fehlgeschlagene E-Mail. https://openbill.dev/de/email#e-mail-log

### 0.6.0

- **Wiederkehrende Dokumente:** Eine Vorlage erzeugt dieselbe Rechnung, dasselbe Angebot, dieselbe Auftragsbestätigung oder dasselbe Textdokument zu festen Terminen als normalen Entwurf (Intervall in Monaten, vorschüssig oder nachträglich, Start, optionales Ende, Pausieren). Der Entwurf bekommt das heutige Datum und den Leistungszeitraum, die Platzhalter `{month}`, `{year}` und `{period}` werden ersetzt; du prüfst und schließt ihn von Hand ab. Neue Seite **Wiederkehrend**, die Karte **Wiederholung** im Editor einer Vorlage, **Als wiederkehrende Vorlage** im Menü eines Dokuments; REST-API `/api/recurring-documents` und vier MCP-Tools. Die Übersicht zeigt erzeugte Entwürfe als *Aus Vorlage erzeugt*. https://openbill.dev/de/recurring-documents
- **Scheduler:** Das Image betreibt jetzt Laravels Scheduler als Dienst neben nginx und PHP-FPM; er erzeugt fällige Entwürfe einmal pro Stunde und holt verpasste Termine nach. In den Compose-Dateien ist nichts nachzutragen. Ohne das Image startest du ihn selbst (Cron `schedule:run` oder `schedule:work`). https://openbill.dev/de/setup#dienste
- Eine Datenbank-Migration legt die Tabelle `recurring_documents` an und ergänzt `documents` um `is_template`, `recurring_document_id` und `recurring_period_start` (der Sperr-Trigger wird damit neu angelegt); sie läuft beim Start. Bestehende Dokumente bleiben unverändert.
- Keine Änderungen an den Compose-Dateien.

### 0.5.0

- **Textdokumente:** ein neuer Dokumenttyp `text` für AGB, Leistungsbeschreibungen und kleine Verträge: Titel und Markdown-Text, optional ein Kunde, ein Kurzname und das Kennzeichen öffentlich. Sie werden mit `T-{YYYY}-{0000}` nummeriert, beim Abschließen auf den Status abgeschlossen gesetzt und zählen nie in Summen oder Kennzahlen. Verfügbar im Editor (neues Dokument → Textdokument), über die REST-API und MCP (`type: text`, `title`, `body`, `slug`, `is_public`). https://openbill.dev/de/documents#textdokumente
- **Textbausteine:** eine neue Art `clause` für wiederverwendbare Klauseln.
- **Templates:** Die mitgelieferten Templates Klar, Kante und Leise (jetzt 1.2.0) setzen ein Textdokument als Titel und Text, ohne Tabelle, Summen, Zahlungsinfo und Rechtshinweise; Liquid kennt `document.title` und `document.body` (HTML aus dem Markdown, nur bei `text`), das Beispielszenario `text_document` zeigt es. **Eigene Templates** ohne `documentTypes` gelten auch für Textdokumente und zeigen ihre leere Tabelle: Ergänze `{% if document.type == "text" %}…{% endif %}` oder begrenze sie mit `documentTypes`. https://openbill.dev/de/templates#textdokumente
- Die Schlüssel `title` und `body` sind jetzt für Dokumentfelder reserviert. Ein bestehendes eigenes Dokumentfeld mit einem dieser Schlüssel wird in Templates bei Textdokumenten vom Kernwert verdeckt (nur dort; andere Typen haben diese Werte nicht).
- **Öffentlicher Link:** Ein abgeschlossenes Textdokument, das öffentlich ist und keinen Kunden hat, ist ohne Anmeldung unter `/legal/<Kurzname>` (neueste Version) und `/legal/<Kurzname>/<Nummer>` (eine Version) lesbar. Prüfe, dass dein Reverse Proxy `/legal/` ohne Anmeldung durchlässt. `DocumentResource` hat `public_url` und `public_latest_url`. https://openbill.dev/de/text-documents#offentlicher-link
- **Anlagen:** Angebote und Auftragsbestätigungen können Textdokumente als Anlagen nennen (per Kurzname). Beim Abschließen wird die neueste Version jeder Anlage eingefroren, das PDF nennt sie mit Nummer und Link, und jede Anlage bleibt ein eigenes PDF. Vorgabe je Dokumenttyp unter Einstellungen → Dokumenttypen. Die mitgelieferten Templates sind jetzt 1.3.0 (eine Zeile *Anlagen* über dem Schlusstext). **Eigene Templates:** `document.attachments` ist ein neuer Kernschlüssel für Angebote und Auftragsbestätigungen; ein eigenes Dokumentfeld mit dem Schlüssel `attachments` wird dort davon überdeckt. https://openbill.dev/de/text-documents#anlagen-an-angeboten
- Eine Datenbank-Migration ergänzt die Spalten `title`, `body`, `slug` und `is_public` in `documents` (der Sperr-Trigger wird mit ihnen neu angelegt) und legt Dokumenttyp und Nummernkreis `text` an; sie läuft beim Start. Bestehende Dokumente bleiben unberührt.
- Keine Änderungen an den Compose-Dateien.

### 0.4.0

- **Rabatt je Position:** Leistungen und optionale Leistungen können einen Rabatt haben, als Prozentsatz (0 bis 100 %, 100 % macht die Zeile kostenlos) oder als festen Betrag in Euro. Im Editor: **Rabatt hinzufügen** im Menü einer Position. Die Zeilensumme ist Menge × Einzelpreis minus Rabatt; Umwandeln, Duplizieren und Stornieren übernehmen ihn, ein Storno schreibt also genau das gut, was die Rechnung berechnet hat. Ein fester Betrag über dem Zeilenbetrag verhindert das Abschließen. Rabatte als eigene Position mit negativem Preis funktionieren wie bisher. https://openbill.dev/de/documents#entwurfe
- **E-Rechnung:** Der Rabatt wird ein Nachlass auf Positionsebene (BG-27) mit Betrag, Prozentsatz und Basis, Grund-Code 95; der Zeilenbetrag ist der rabattierte. https://openbill.dev/de/e-invoice#rabatte
- **REST-API und MCP:** Positionen nehmen und liefern `discount_type` (`percent`, `amount` oder `null`) und `discount_value` (`"10"`, `"50.00"`); `totals.lines` hat neben `net` auch `before_discount` und `discount`. Clients, die `groups` ohne diese Schlüssel schicken, entfernen einen Rabatt, wie bei jedem weggelassenen Positionsfeld. https://openbill.dev/de/api#entwurfe-speichern
- **Templates:** Positionen haben `has_discount`, `discount_type`, `discount_value`, `discount_amount` und `total_before_discount`; `total` ist der rabattierte Betrag. Die mitgelieferten Templates Klar, Kante und Leise (jetzt 1.1.0) zeigen den Rabatt an seiner Position, das Wort `discount` steht im Vokabular von `t`. Eigene Templates funktionieren weiter, zeigen aber nur das rabattierte `total`, bis du den Rabatt ergänzt: https://openbill.dev/de/templates#rabatte
- Diese Schlüssel sind jetzt für Positionsfelder reserviert: `has_discount`, `discount_type`, `discount_value`, `discount_amount`, `total_before_discount`. Ein eigenes Positionsfeld mit einem dieser Schlüssel wird in Templates vom Rabatt verdeckt.
- Die Beispielrechnung `long_invoice` hat zwei rabattierte Zeilen.
- Eine Datenbank-Migration ergänzt die Spalten `discount_type` und `discount_value` in `positions`; sie läuft beim Start. Bestehende Positionen haben keinen Rabatt, abgeschlossene Dokumente behalten ihre Summen.
- Keine Änderungen an den Compose-Dateien.

### 0.3.1

- **Sicherheitsupdate:** PHP 8.4.27 behebt zwei kritische Lücken in PHP selbst, über die sich ohne Anmeldung Code ausführen lässt (CVE-2026-109618, CVE-2026-109619). Jetzt aktualisieren: https://www.php.net/archive/2026.php#2026-10-21-5
- Das Image basiert jetzt auf `serversideup/php` v5.0.2 (vorher v4.5.1 mit PHP 8.4.23). Dazu kommt nginx 1.30.6 mit Fixes für fünf nginx-Lücken.
- `TRUSTED_PROXY=off`: nginx schreibt die Client-IP nicht selbst um, über weitergeleitete Header entscheidet wie bisher nur `TRUSTED_PROXIES`. Keine Änderung für Setups mit Reverse Proxy davor: https://openbill.dev/de/reverse-proxy
- Aktualisieren: `docker compose pull && docker compose up -d`
- Keine Änderungen an den Compose-Dateien.

### 0.3.0

- **GiroCode auf Rechnungen:** Templates bekommen `document.payment_qr`, einen EPC-QR-Code (SVG-Data-URL), den Banking-Apps scannen, um die SEPA-Überweisung auszufüllen: Name und IBAN/BIC deiner Organisation, die Summe und die Rechnungsnummer als Verwendungszweck. Befüllt ist er nur bei abgeschlossenen Rechnungen mit einer Summe über null und einer IBAN in den Organisationseinstellungen. Die mitgelieferten Templates drucken ihn nicht; bau ihn in dein eigenes Template ein: https://openbill.dev/de/templates#girocode
- Neuer Liquid-Filter `iban` gibt eine IBAN in Vierergruppen aus (`org.iban | iban`).
- `payment_qr` ist jetzt ein reservierter Schlüssel für Dokumentfelder: Ein eigenes Dokumentfeld mit diesem Schlüssel wird in Templates vom GiroCode verdeckt.
- Keine Änderungen an den Compose-Dateien.

### 0.2.1

- Der Dialog **Neues Dokument** bietet nur noch die Arten an, die dort entstehen können (Angebot, Auftragsbestätigung, Rechnung). Stornos entstehen weiter aus einer Rechnung; die ausgegraute Karte ist weg, und die übrigen Karten haben Platz für ihre Namen.
- Template-Galerie: Die Knöpfe einer Karte brechen auf schmalen Karten um, statt aus der Karte zu laufen.
- Keine Änderungen an den Compose-Dateien.

### 0.2.0

- **Kundennummern frei gestaltbar:** neuer Bereich Einstellungen → Kunden mit einem Nummernkreis wie bei den Dokumenttypen (Platzhalter `{YYYY}`, `{YY}`, `{MM}`, `{0000}`, optional jedes Jahr neu, nächste Nummer, Live-Vorschau). Neue Kunden ohne Nummer bekommen die nächste Nummer dieses Kreises; von Hand eingetragene Nummern bleiben, wie sie sind. Beim Update setzt der Kreis die bisher vergebenen Nummern fort (zum Beispiel `K-1004` → `K-{0000}` ab 1005, sonst `C-{0000}` ab 1001) – es ändert sich also nichts, bis du das Muster umstellst. Details: https://openbill.dev/de/settings#kunden
- REST-API: `GET/PATCH /api/customer-numbering` und `GET /api/customer-numbering/preview`; das MCP-Tool `get-settings` liefert zusätzlich `customer_numbering`.
- Die nächste Nummer in den Dokumenttyp-Einstellungen überspringt jetzt schon vorhandene Nummern, wie beim Abschließen.
- Keine Änderungen an den Compose-Dateien.

### 0.1.1

- **Compose-Datei geändert:** Port `7739` von openbill ist jetzt auf allen Adressen des Hosts veröffentlicht (als `7739:8080`), nicht mehr nur auf `127.0.0.1`. Ein Reverse Proxy im Container, etwa Nginx Proxy Manager in Dockge, kann jetzt an `<server>:7739` weiterleiten (vorher kam `502 Bad Gateway`). `docker-compose.yml` neu laden bzw. die neue `docker-compose.standalone.yml` einfügen. Mit `OPENBILL_BIND=127.0.0.1` in deiner `.env` bleibt der Port lokal. Möglichkeiten zum Absichern: https://openbill.dev/de/reverse-proxy
- Dokumentation: Haftungshinweis (keine Steuer- oder Rechtsberatung, keine Gewährleistung) in README, Einrichtung und E-Rechnung.

### 0.1.0

- Erstes Release: Angebote, Auftragsbestätigungen, Rechnungen und Stornos mit eigenen Feldern auf jeder Ebene, Positionen in Gruppen, Liquid-Templates (Klar, Kante, Leise und eigene, mit dem Template-Toolkit), E-Rechnungen nach EN 16931 als PDF/A-3 mit eingebetteter XML, REST-API und MCP-Server, auf Englisch und Deutsch.
- Image `baeroe/openbill:0.1.0` für `linux/amd64` und `linux/arm64`. Läuft als Docker-Compose-Stack mit MariaDB 11.4 und Gotenberg 8, siehe [Einrichtung](https://github.com/baeroe/openbill/blob/main/docs/de/setup.md).
- Dokumentation: https://openbill.dev/de/
