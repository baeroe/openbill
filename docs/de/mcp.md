# MCP

openbill hat einen MCP-Server unter `<APP_URL>/mcp`. Darüber suchen Agenten wie Claude Code oder Codex Kunden und Dokumente, schreiben Entwürfe, schließen sie ab, geben PDF-Links heraus und arbeiten an Templates – nach denselben Regeln wie die App und die [REST-API](/de/api): Ein abgeschlossenes Dokument lässt sich nicht mehr ändern, eigene Felder werden geprüft, und jeder Schritt wird mit dem Token protokolliert, der ihn ausgeführt hat.

## Verbinden

Leg unter **Einstellungen → API & MCP** einen Token an: **Neuer Token**, ein Name (zum Beispiel das Gerät) und die Fähigkeit **MCP**. openbill zeigt den Token einmal an, zusammen mit den Einrichtungsbefehlen, in denen deine URL und der Token schon stehen. Leg pro Gerät einen Token an, dann kannst du sie einzeln widerrufen; die Liste zeigt, wann jeder Token zuletzt benutzt wurde.

**Claude Code** (`--scope user` für alle Projekte, `--scope local` für das aktuelle):

```bash
claude mcp add --transport http --scope user openbill https://openbill.example.com/mcp --header "Authorization: Bearer <token>"
```

**Codex:** in `~/.codex/config.toml` (alle Projekte) oder `.codex/config.toml` in einem vertrauenswürdigen Projekt eintragen. Die Projektdatei nicht ins Git einchecken, sie enthält den Token.

```toml
[mcp_servers.openbill]
url = "https://openbill.example.com/mcp"
http_headers = { "Authorization" = "Bearer <token>" }
```

**Andere Clients** mit `mcpServers`-Konfiguration (zum Beispiel `.mcp.json`):

```json
{
  "mcpServers": {
    "openbill": {
      "type": "http",
      "url": "https://openbill.example.com/mcp",
      "headers": { "Authorization": "Bearer <token>" }
    }
  }
}
```

Ohne Einstellungsseite legt der Artisan-Befehl aus [REST-API → Anmeldung](/de/api#anmeldung) ebenfalls einen Token an: mit `--ability=mcp`.

## Rechte

Nur ein Token mit der Fähigkeit `mcp` kommt hinein. Ohne Token oder mit einem widerrufenen oder abgelaufenen antwortet der Server mit `401`, ein Token ohne `mcp` bekommt `403`. Die Anmeldung im Browser gilt für `/mcp` nicht. Ein `mcp`-Token erreicht keinen REST-Endpunkt – gib einem Token mehrere Fähigkeiten, wenn ein Skript beides braucht.

Ein `mcp`-Token darf alles, was die Tools anbieten, außer E-Mails versenden, auch Dokumente abschließen und Rechnungen als bezahlt markieren, im Namen der Person, die ihn angelegt hat. Tools, die Daten ändern oder abschließen, sind als destruktiv markiert (`destructiveHint`), lesende als read-only, damit Clients vor dem Ausführen nachfragen können; die Server-Anweisungen sagen Agenten außerdem, vor Abschließen, Stornieren und „bezahlt“ nachzufragen.

## Tools

| Tool | Was es tut |
|---|---|
| `get-overview` | Kennzahlen (offen, überfällig, Angebote, bezahlt; Rechnungen zählen mit dem, was nach Teilstornos übrig ist), Dokumente, die Aufmerksamkeit brauchen, zuletzt bearbeitete |
| `list-customers`, `get-customer` | Kunden mit Ansprechpartnern; Suche und Seiten |
| `create-customer`, `update-customer` | Kunden anlegen oder ändern; `contacts` ist die vollständige Liste |
| `list-documents`, `get-document` | Dokumente in Kurzform mit Filtern; ein Dokument vollständig mit Summen und offenen Prüfpunkten (abgeschlossene öffentliche Texte auch mit `public_url`; `last_sent_at` und seine `mails` in Kurzform) |
| `create-document`, `update-document` | Entwurf anlegen (Angebot, Auftragsbestätigung, Rechnung, Text) oder ändern; Textdokumente nehmen `title`, `body` (Markdown), `slug` und `is_public` statt Gruppen, Angebote und Auftragsbestätigungen `attachments` (Kurznamen abgeschlossener Textdokumente); `groups` ersetzt alle Gruppen und Positionen, eine Position kann einen Rabatt haben (`discount_type` `percent` oder `amount`, `discount_value`); alle Typen außer Text nehmen den Mailtext `mail_subject` und `mail_body` |
| `duplicate-document` | Dokument in einen neuen Entwurf kopieren |
| `finalize-document` | Prüfen, Nummer vergeben, PDF (und E-Rechnungs-XML) archivieren – nicht umkehrbar |
| `set-document-status` | Angenommen, abgelehnt, erledigt, bezahlt, zurück auf offen |
| `convert-document` | Angenommenes Angebot in Auftragsbestätigung oder Rechnung, Auftragsbestätigung in Rechnung |
| `cancel-invoice` | Storno-Entwurf einer offenen oder bezahlten Rechnung (für ein Teilstorno Positionen verringern) |
| `send-document` | Ein abgeschlossenes Dokument an den Kunden mailen (braucht `documents:send`, siehe [unten](#e-mail)) |
| `list-mails` | Das E-Mail-Log: Status, Empfänger, jeder gescheiterte Versuch mit Fehler, Message-ID, Antwort des Mailservers |
| `get-document-pdf-url` | Signierte Links zum PDF (und zum XML einer E-Rechnung), 15 Minuten, ohne Token; ein abgeschlossenes Angebot nennt auch die Links seiner eingefrorenen Anlagen |
| `list-field-definitions`, `save-field-definition` | Eigene Felder auflisten, anlegen, ändern |
| `list-templates`, `get-template`, `update-template` | Templates mit Liquid- und CSS-Quellen; mitgelieferte sind schreibgeschützt |
| `render-template-preview` | Liquid-Fehler mit Zeile, Seitenzahl, fehlende Felder und ein Text-Auszug – nie HTML |
| `get-settings`, `update-organization` | Organisation (mit der Antwortadresse `mail_reply_to` und `mail_configured`), Dokumenttypen (mit den Mail-Vorgaben) und Kundennummern; Organisation ändern |
| `list-tax-rates-and-units`, `list-text-blocks` | IDs von Steuersätzen und Einheiten für Positionen, Textbausteine (Einleitung, Schluss, Zahlung, Hinweis, Klausel, E-Mail) |
| `list-recurring-documents` | Pläne wiederkehrender Dokumente mit Intervall, Zeitpunkt, nächsten Terminen und deren Leistungszeiträumen, gefiltert nach Kunde und Typ |
| `create-recurring-document`, `update-recurring-document` | Plan mit neuer Vorlage oder einer Kopie von `from_document_id` anlegen; ändern, `paused` pausiert oder setzt fort. Löschen geht nur in der App oder über die REST-API |
| `generate-recurring-document` | Den Entwurf des nächsten Termins jetzt erzeugen und zurückgeben |

## Resources

| URI | Inhalt |
|---|---|
| `openbill://docs/liquid-reference` | Die englische Seite [Templates](/en/templates) als Markdown, mit der Liquid-Referenz (zur Laufzeit aus der Doku gelesen) |
| `openbill://schema/fields` | Alle Felder, die ein Template nutzen kann, je Ebene, mit den eigenen Feldern, als JSON |

## Templates gestalten

Ein Agent kann ein Template direkt in der Instanz gestalten oder ändern: `list-templates`, dann `get-template` für die Quellen, `render-template-preview` mit den geänderten Teilen, um sie ohne Speichern zu prüfen (Fehler mit Zeile, Seitenzahl, Felder, die das Manifest erwartet, die openbill aber nicht kennt), und `update-template` zum Speichern. Mitgelieferte Templates sind schreibgeschützt: vorher im Template-Editor duplizieren. Soll stattdessen ein Coding-Agent an den Dateien in deinem eigenen Editor mit Live-Vorschau arbeiten, siehe [Template-Toolkit → Mit einem KI-Agenten arbeiten](/de/template-toolkit#mit-einem-ki-agenten-arbeiten).

## Wiederkehrende Dokumente

`create-recurring-document` legt einen Plan an (Name, `interval_months`, `timing` `advance` = vorschüssig oder `arrears` = nachträglich, `start_on`, optional `end_on`), mit einer ausgeblendeten Vorlage: neu (`type`, optional `customer_id`) oder als Kopie von `from_document_id`. Die Vorlage ist ein Dokument wie jedes andere: lesen und füllen mit `get-document` und `update-document` über `template_document_id` aus der Antwort. Texte, Gruppentitel, Positionsnamen und -beschreibungen dürfen `{month}`, `{year}` und `{period}` enthalten; jeder erzeugte Entwurf ersetzt sie durch seinen Leistungszeitraum. Der Scheduler erzeugt die Entwürfe an den Terminen; `generate-recurring-document` erzeugt den nächsten sofort. `update-recurring-document` ändert den Plan (Start, Intervall und Zeitpunkt nur bis zum ersten Entwurf) und pausiert ihn mit `paused: true`. Erzeugte Entwürfe schließt man wie jeden anderen mit `finalize-document` ab. Dieselben Pläne über HTTP: [REST-API](/de/api).

## E-Mail

`send-document` verschickt ein abgeschlossenes Angebot, eine Auftragsbestätigung, Rechnung oder Stornorechnung – eine echte E-Mail an den Kunden, deshalb das einzige Tool, das als nach außen wirkend markiert ist (`openWorldHint`). Der Token braucht neben `mcp` die Fähigkeit `documents:send` (sonst `missing_ability`). Argumente: `id`, optional `to` (1 bis 10 Adressen), `subject` und `body` (nur für diese E-Mail), `bcc_self`. `to` darf nur die E-Mail-Adresse des Kunden des Dokuments, eines seiner Kontakte oder die Antwortadresse enthalten (sonst `recipient_not_allowed`): Für eine neue Adresse lege sie zuerst mit `update-customer` als Kontakt an. Die E-Mail wird eingereiht; `list-mails` (Filter `status`, `kind`, `document_id`, `customer_id`, `date_from`, `date_to`, `q`) zeigt, ob sie rausging, mit jedem gescheiterten Versuch und seinem Fehler. Log und Fehlersuche: [E-Mail](/de/email).

## Antworten und Fehler

- Antworten sind JSON im Format der REST-API mit `Accept: application/json`: Schlüssel in snake_case, Beträge und Mengen als Strings (`"1130.50"`), `null` für leere Werte. Kunden und Dokumente kommen seitenweise: `page`, `per_page` (bis 100); die Antwort hat `items`, `total` und `has_more`.
- Beträge und Mengen auch als Strings schicken. Zahlen mit Nachkommastellen werden abgelehnt, damit unterwegs nichts gerundet wird.
- Ungültige Eingaben nennen jedes Feld mit seinem Pfad:

```text
Invalid input:
- groups.0.positions.0.custom.billable: The field must be true or false.
```

- Eine Ablehnung nennt ihren Grund, zum Beispiel `(reason: document_locked)`. Scheitert das Abschließen an fehlenden Angaben (`compliance_failed`), listet der Fehler jeden Prüfpunkt mit Pfad auf, etwa `document.custom.po_number` oder `org.vat_id`. Mit `Accept-Language: de` kommen die Meldungen auf Deutsch.

## Grenzen

- 300 Anfragen pro Minute und Token, Anfragen bis 2 MB.
- `render-template-preview` rendert höchstens 20-mal pro Minute und Token ein PDF, um die Seiten zu zählen; darüber ist `page_count` `null` und `page_count_skipped` `rate_limited` (der Rest der Vorschau kommt trotzdem). Das Abschließen braucht denselben PDF-Dienst, eine Agenten-Schleife kann ihn so nicht blockieren.
- Download-Links laufen nach 15 Minuten ab; ein Link zu einem Entwurf funktioniert nicht mehr, sobald sich der Entwurf ändert.
- Keine Dateien über MCP: PDFs und XML kommen als Links, Template-Assets und das Logo werden in der App oder über die REST-API hochgeladen.
- Kein OAuth: Connectoren, die OAuth verlangen (zum Beispiel in claude.ai), können sich nicht verbinden; nimm einen Client, der den Token als Header schickt.
