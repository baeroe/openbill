# E-Mail

openbill verschickt abgeschlossene Angebote, Auftragsbestätigungen, Rechnungen und Stornos an den Kunden: das archivierte PDF, bei E-Rechnungen das XML und die eingefrorenen Anlagen eines Angebots (zum Beispiel deine AGB) als eigene Dateien. Jede E-Mail landet im **E-Mail-Log**: Nachweis, was wann an wen rausging, und die Stelle, an der du siehst, warum eine E-Mail nicht rausging.

## Senden

Vor der ersten E-Mail:

- Der Server braucht `MAIL_MAILER=smtp`, den Mailserver und `MAIL_FROM_ADDRESS` (siehe [Einrichtung → E-Mail](/de/setup#e-mail)). Ohne sie wird das Senden mit `mail_not_configured` abgelehnt.
- Die Organisation braucht eine Antwortadresse (**Einstellungen → Organisation → Antworten an**, sonst ihre E-Mail-Adresse). Antworten deiner Kunden gehen dorthin; „Kopie an mich“ schickt eine Blindkopie dorthin. Ohne Adresse wird das Senden mit `mail_reply_to_missing` abgelehnt.
- **Einstellungen → Organisation → Testmail senden** prüft den Mailserver sofort.

Eine E-Mail trägt Betreff und Text des Dokuments (siehe [Mailtext](/de/documents#mailtext)), als reiner Text gerendert; für eine E-Mail lässt sich ein anderer Betreff oder Text mitschicken. Empfänger ist ohne Angabe die E-Mail-Adresse des Ansprechpartners des Dokuments, sonst des Kunden. Entwürfe, Vorlagen wiederkehrender Dokumente und Textdokumente werden nie verschickt.

In der App: **Senden** im Editor eines abgeschlossenen Dokuments und die Karte **Versand** (siehe [Dokument-Editor](/de/documents#dokument-editor)). Senden reiht die E-Mail nur ein; ein Queue-Worker verschickt sie einen Moment später (im Docker-Image läuft er von selbst, siehe [Einrichtung → E-Mail](/de/setup#e-mail)). Über die REST-API: `POST /api/documents/{id}/send` (siehe [REST-API → E-Mail](/de/api#e-mail)); über MCP: `send-document` (siehe [MCP](/de/mcp#e-mail)).

## E-Mail-Log

![Das E-Mail-Log mit einer verschickten und einer fehlgeschlagenen E-Mail, das Detail der fehlgeschlagenen geöffnet](/screenshots/de/mail-log.png)

In der App ist das Log die Seite **E-Mail-Log** in der Navigation. Sie listet jede E-Mail, die neueste zuerst, mit Zeit, Status, Empfängern, Betreff und Dokument (ein Link in den Editor); filtern lässt sich nach Status, Art (*Dokument* oder *Test*), Kunde und Zeitraum, suchen nach Empfänger oder Betreff. Ein Klick auf eine E-Mail öffnet ihr Detail: Absender, Empfänger, Antwortadresse, Blindkopie, Betreff und Text, die Anhänge mit SHA-256, Message-ID, die Antwort des Mailservers und jeden gescheiterten Versuch mit Fehler. Dort lädst du die `.eml` herunter und sendest eine fehlgeschlagene E-Mail erneut. Die Karte **Versand** im Editor und die Übersicht führen direkt zum Eintrag.

Jede E-Mail ist eine Zeile im Log, auch Testmails. Eine Zeile wird nie geändert oder gelöscht: Was beim Senden eingefroren wurde (Absender, Empfänger, Blindkopie, Antwortadresse, Betreff, Text, Anhänge mit SHA-256, wer gesendet hat), bleibt, wie es ist.

| Status | Bedeutung |
|---|---|
| `queued` | wartet auf den Queue-Worker (oder nach einem Fehler auf den nächsten Versuch) |
| `sent` | der Mailserver hat die E-Mail angenommen |
| `failed` | drei Versuche sind gescheitert, oder eine Archivdatei passte nicht mehr zu ihrer Prüfsumme |

Der Worker versucht es dreimal, im Abstand von 1, 5 und 15 Minuten. Jeder gescheiterte Versuch bleibt mit Zeit und Fehler erhalten (`attempts`); Zugangsdaten tauchen darin nie auf. **Erneut senden** legt bei einer fehlgeschlagenen E-Mail eine neue Zeile mit demselben eingefrorenen Inhalt an (`retry_of_id` zeigt auf die fehlgeschlagene) und reiht sie ein; die fehlgeschlagene bleibt.

`GET /api/mails` listet das Log (Filter `status`, `kind`, `document_id`, `customer_id`, `date_from`, `date_to`, `q`), `GET /api/documents/{id}` zeigt `last_sent_at` und die E-Mails des Dokuments. Die Übersicht nennt Dokumente, deren E-Mail fehlgeschlagen ist oder seit mehr als 15 Minuten in der Warteschlange steht; die Zeile öffnet den Eintrag im Log.

## Nachweis

Eine gesendete E-Mail behält:

- `message_id`: den Header `Message-ID`, gleich in der Kopie jedes Empfängers.
- `server_response`: die Antwort des SMTP-Servers auf die E-Mail, z. B. `250 2.0.0 Ok: queued as 4F3D…` – die Quittung des Mailservers.
- die E-Mail genau so, wie sie gesendet wurde, als `.eml` (`GET /api/mails/{id}/eml`, geprüft gegen `eml_sha256`). Sie liegt im Daten-Volume unter `mails/<Jahr>/` neben den archivierten PDFs und gehört zur [Datensicherung](/de/backup).
- das Ereignis `sent` im Protokoll des Dokuments (fehlgeschlagene: `send_failed`).

Die Anhänge sind die Archivdateien; ihre SHA-256 wird vor jedem Versuch geprüft, eine E-Mail trägt also nie eine andere Datei als die archivierte.

## Fehlersuche

| Was du siehst | Ursache | Was tun |
|---|---|---|
| `mail_not_configured` | kein Mailserver eingerichtet | `MAIL_*` setzen, Stack neu starten ([Einrichtung → E-Mail](/de/setup#e-mail)) |
| `mail_reply_to_missing` | die Organisation hat weder Antwortadresse noch E-Mail-Adresse | in den Einstellungen eintragen |
| viele Minuten `queued` | der Queue-Worker läuft nicht | Image: Container-Log ansehen; eigener Server: `php artisan queue:work` starten |
| `failed` mit `Connection could not be established` | falscher Host oder Port, Firewall | `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` prüfen, dann **Erneut senden** |
| `failed` mit `535` oder `authentication` | falscher Benutzer oder falsches Passwort | `MAIL_USERNAME`, `MAIL_PASSWORD` prüfen |
| `failed` mit `Archive corrupted` | eine Archivdatei fehlt oder wurde verändert | Daten-Volume aus der Sicherung wiederherstellen |

## Empfänger für Agenten

Die Sitzung der App darf an jede Adresse senden. API-Tokens und MCP-Agenten brauchen die Fähigkeit `documents:send` (REST zusätzlich `api:write`, MCP zusätzlich `mcp`) und dürfen nur an Adressen aus den Stammdaten senden: die E-Mail-Adresse des Kunden des Dokuments, eines seiner Kontakte oder die Antwortadresse (ohne Groß-/Kleinschreibung verglichen). Jede andere Adresse wird mit `422` `recipient_not_allowed` an `to.<Index>` abgelehnt. So kann ein Agent, der einen manipulierten Text gelesen hat, keine Dokumente an Fremde schicken. Für eine neue Adresse lege sie zuerst als Kontakt des Kunden an.

## Grenzen

- **Mindestens einmal:** Hält der Worker an, nachdem der Mailserver eine E-Mail angenommen hat, aber bevor openbill das gespeichert hat, schickt der nächste Versuch sie ein zweites Mal. Scheitert nach der Annahme nur das Ablegen der `.eml`, bleibt die E-Mail `sent` ohne `.eml` (das Server-Log sagt es), damit sie nicht doppelt rausgeht.
- Bounces und Lesebestätigungen werden nicht erfasst: `sent` heißt vom eigenen Mailserver angenommen, nicht zugestellt.
- Jedes Senden ist eine neue E-Mail; openbill hält dich nicht davon ab, dasselbe Dokument zweimal zu schicken.
