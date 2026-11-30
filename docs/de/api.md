# REST-API

openbill hat unter `/api` eine REST-API. Die Oberfläche, KI-Agenten und das Template-Toolkit nutzen dieselben Endpunkte, und jede Änderung läuft durch dieselben Regeln: Ein abgeschlossenes Dokument lässt sich nicht mehr ändern, eigene Felder werden geprüft, jeder Schritt wird protokolliert.

Die interaktive Referenz (Swagger UI) liegt unter `/api/docs`, das OpenAPI-Dokument unter `/api/docs.jsonopenapi`. Beide funktionieren ohne Token.

## Anmeldung

Ein Token wird im Header `Authorization` mitgeschickt:

```bash
export OPENBILL_URL=https://openbill.ddev.site   # deine Instanz
export OPENBILL_TOKEN='01J…|openbill_…'

curl -H "Authorization: Bearer $OPENBILL_TOKEN" -H 'Accept: application/json' "$OPENBILL_URL/api/documents"
```

Tokens entstehen in der App unter **Einstellungen → API & MCP** (siehe [MCP](/de/mcp#verbinden)) oder auf der Kommandozeile. Der Token wird nur einmal angezeigt:

```bash
php artisan app:create-token admin@example.com --name=agent --ability=api:read --ability=api:write
# in DDEV: ddev artisan app:create-token …
```

| Fähigkeit | Erlaubt |
|---|---|
| `api:read` | alle Ressourcen lesen, PDF/XML herunterladen, Positionsvorschläge, Vorschau |
| `api:write` | alles aus `api:read` und zusätzlich anlegen, ändern, löschen |
| `templates:render` | Vorschau: `POST /api/render`, `GET /api/render/sources`, `GET /api/render/schema`. **Das ist lesender Zugriff auf alle Dokumente:** Der Token kann jedes Dokument gerendert sehen (Kunde, Adresse, Positionen, Beträge), und `render/sources` listet die letzten Dokumente mit Nummer und Kundenname. Das Toolkit braucht das, um Templates mit echten Dokumenten anzusehen. |
| `templates:write` | **ein** Template lesen und schreiben (`--template=<id>`): `GET /api/templates/{id}`, `GET /api/templates/{id}/package`, `PUT /api/templates/{id}/files`. Der Download des [Template-Toolkits](/de/template-toolkit) legt so einen Token zusammen mit `templates:render` an; so ein gebundener Token rendert (`POST /api/render`) nur mit seinem eigenen Template, das er als `template_id` nennt (fehlend oder fremd → 403). |
| `mcp` | nur der [MCP-Server](/de/mcp) (kein REST-Endpunkt) |
| `documents:send` | Dokumente per E-Mail versenden, zusammen mit `api:write` (REST) oder `mcp` (MCP), und nur an Adressen aus den Stammdaten des Kunden (siehe [E-Mail](#e-mail)); keine andere Fähigkeit schließt sie ein |

Ohne gültigen Token antwortet die API mit `401`, mit einem Token ohne passende Fähigkeit mit `403`. Ein widerrufener oder abgelaufener Token bekommt `401`.

Die openbill-Oberfläche selbst nutzt die API mit ihrer Anmeldung (Session), im Browser ist kein Token nötig.

## Formate

- `Accept: application/json` – einfaches JSON. Listen sind Arrays der aktuellen Seite.
- `Accept: application/ld+json` (Standard) – JSON-LD. Listen sind Objekte mit `member`, `totalItems` und `view` (Links auf erste, letzte, nächste und vorige Seite).
- Feldnamen in snake_case. Beträge und Mengen sind Strings (`"1130.50"`, `"10.0000"`); Zahlen mit Nachkommastellen in einer Anfrage werden abgelehnt. Datumswerte `YYYY-MM-DD`, IDs sind ULIDs.
- Jedes Feld einer Ressource ist immer vorhanden; Felder ohne Wert sind `null` (zum Beispiel `"number": null` eines Entwurfs).
- Kunden- und Dokumentlisten sind seitenweise: `?page=2&itemsPerPage=50` (bis 100, Standard 30).
- `PATCH` ändert nur die mitgeschickten Schlüssel. `groups` eines Dokuments und `contacts` eines Kunden ersetzen immer die ganze Liste (mit der `id` einer Gruppe, Position oder eines Ansprechpartners bleibt er erhalten).
- Mit `Accept-Language: de` kommen Meldungen auf Deutsch.

## Fehler

Jeder Fehler ist `application/problem+json`:

```json
{
  "type": "urn:openbill:problem:document_locked",
  "title": "Konflikt",
  "status": 409,
  "detail": "INV-2026-0007 ist abgeschlossen und lässt sich nicht mehr ändern.",
  "reason": "document_locked",
  "document_id": "01J…",
  "number": "INV-2026-0007"
}
```

`reason` ist stabil und für Programme gedacht:

| Status | `reason` | Zusätzliche Felder |
|---|---|---|
| 400 | `bad_request` (Body ist kein JSON-Objekt) | |
| 401 | `unauthenticated` | |
| 403 | `forbidden` | |
| 404 | `not_found` | |
| 409 | `document_locked` | `document_id`, `number` |
| 409 | `status_transition`, `conversion`, `duplicate_cancellation`, `cancellation_needs_invoice`, `cancellation_source`, `cancellation_customer`, `no_e_invoice`, `customer_has_finalized_documents`, `template_built_in`, `template_in_use` | |
| 422 | `validation_failed` | `violations: [{path, message}]` |
| 422 | `compliance_failed` (Abschließen) | `violations: [{path, message, code}]` |
| 422 | `template_render_failed` (Abschließen) | `errors: [{part, file, line, message}]` |
| 422 | `einvoice_invalid` | `errors: [Meldung]` |
| 429 | `too_many_requests` | |
| 503 | `pdf_render_failed` (PDF-Dienst nicht erreichbar, später erneut versuchen) | |

Pfade gibt es in zwei Formen. Die **Validierung** nutzt die Stelle in der Anfrage: `groups.0.positions.1.custom.ticket` ist das eigene Feld `ticket` der zweiten Position in der ersten Gruppe. Die **Prüfung** (`issues` eines Entwurfs, `compliance_failed`) nutzt IDs, weil sie das gespeicherte Dokument beschreibt: `positions.01J….unit`, `document.custom.project_name`, `customer.address`.

## Ressourcen

| Ressource | Endpunkte |
|---|---|
| Kunden | `GET/POST /api/customers` (`?q=`), `GET/PATCH/DELETE /api/customers/{id}` |
| Dokumente | `GET/POST /api/documents` (`?type= &status= &customer_id= &q= &date_from= &date_to= &sort=`), `GET/PATCH/DELETE /api/documents/{id}` |
| Dokument-Aktionen | `POST /api/documents/{id}/finalize`, `…/status` (`{"status": "accepted"}`), `…/convert` (`{"type": "invoice"}`), `…/cancel`, `…/duplicate` |
| Downloads | `GET /api/documents/{id}/pdf` (`?inline=1`), `GET /api/documents/{id}/xml` |
| Mail-Vorschau | `GET /api/documents/{id}/mail-preview` (siehe [Vorschau](#vorschau)) |
| E-Mail | `POST /api/documents/{id}/send`, `GET /api/mails` (`?status= &kind= &document_id= &customer_id= &date_from= &date_to= &q=`), `GET /api/mails/{id}`, `GET /api/mails/{id}/eml`, `POST /api/mails/{id}/retry` (siehe [unten](#e-mail)) |
| Wiederkehrende Dokumente | `GET/POST /api/recurring-documents` (`?customer_id= &type=`), `GET/PATCH/DELETE /api/recurring-documents/{id}`, `POST …/{id}/pause`, `…/resume`, `…/generate` (siehe [unten](#wiederkehrende-dokumente)) |
| Positionsvorschläge | `GET /api/position-suggestions` (`?q= &limit=`) |
| Eigene Felder | `GET/POST /api/field-definitions` (`?scope= &doc_type=`), `GET/PATCH/DELETE /api/field-definitions/{id}` |
| Steuersätze, Einheiten | `GET/POST /api/tax-rates`, `/api/units` (`?include_archived=1`), `GET/PATCH/DELETE …/{id}` – `DELETE` archiviert |
| Textbausteine | `GET/POST /api/text-blocks` (`?kind=`), `GET/PATCH/DELETE /api/text-blocks/{id}` |
| Dokumenttypen | `GET /api/document-types`, `GET/PATCH /api/document-types/{type}` (Profil, Template, Texte, Fristen, Nummernkreis) |
| Organisation | `GET/PATCH /api/organization` |
| Kundennummern | `GET/PATCH /api/customer-numbering` (`pattern`, `reset_yearly`, `next_value`; `next_number` nur lesend) |
| Templates | `GET /api/templates`, `POST /api/templates` (Paket-ZIP als Multipart-Feld `package`), `GET/DELETE /api/templates/{id}`, `PUT /api/templates/{id}/files`, `GET /api/templates/{id}/package` |
| Vorschau | `POST /api/render`, `GET /api/render/sources`, `GET /api/render/schema` |

Zusätzliche Endpunkte:

| Endpunkt | Was er tut |
|---|---|
| `POST /api/templates/{id}/duplicate` | bearbeitbare Kopie eines Templates (auch eines mitgelieferten), 201 |
| `POST /api/field-definitions/reorder` | Reihenfolge aller Felder einer Ebene: `{"scope", "ids"}` |
| `POST /api/uploads`, `GET /api/uploads/{name}` | Bild für ein Bildfeld (multipart `file`, höchstens 1 MB); `path` der Antwort ist der Feldwert |
| `GET`, `POST`, `DELETE /api/organization/logo` | Logo der Organisation (multipart `logo`) |
| `GET /api/document-types/{type}/number-preview?pattern=…&reset_yearly=1&next_value=…` | nächste Nummer für ein noch nicht gespeichertes Muster |
| `GET /api/customer-numbering/preview?pattern=…&reset_yearly=1&next_value=…` | dasselbe für Kundennummern |
| `POST /api/tax-rates/{id}/restore`, `POST /api/units/{id}/restore` | macht das archivierende `DELETE` rückgängig |

Kunden haben `supply_type` (`goods` oder `services`, Standard `services`) und `customer_kind` (`business` oder `consumer`, Standard `business`); bei Kunden außerhalb der EU entscheiden sie zwischen Steuerkategorie `G`, `O` (Dienstleistungen an Unternehmen) und dem normalen Satz (Dienstleistungen an Privatpersonen) (siehe [E-Rechnung](/de/e-invoice#steuern)). Die Benutzerverwaltung (`/api/users`, `/api/users/{id}/disable|enable`, `/api/invitations`) und das Ändern des eigenen Passworts (`PUT /api/account/password`) stehen nur der Sitzung der App offen, nie Tokens; deaktivierte Konten bekommen keine API-Tokens, ihre vorhandenen funktionieren nicht mehr.

Ein Dokument in einer Liste hat die Kurzform (Nummer, Status, Kunde, Summen, Datumswerte). Abgeschlossene Rechnungen haben zusätzlich `open_amount`: die Bruttosumme abzüglich abgeschlossener (Teil-)Stornos, also was noch geschuldet ist, solange die Rechnung offen ist (`null` bei anderen Dokumenten und Entwürfen). Ein Storno muss mehr als 0 und höchstens diesen Betrag gutschreiben; sonst antwortet das Abschließen mit `compliance_failed` und dem Code `cancellation_not_credit` bzw. `cancellation_exceeds_invoice` am Pfad `positions`. `GET /api/documents/{id}` ergänzt Texte, eigene Felder, `groups` mit ihren Positionen, `totals` (netto, Steuer, brutto, Steueraufschlüsselung, Rechtshinweise, je Position der Zeilenbetrag vor und nach dem Rabatt) und bei Entwürfen `issues`: alles, was das Abschließen noch bemängeln würde.

Textdokumente (`type: text`, `GET /api/documents?type=text`) entstehen mit `POST /api/documents` und nehmen statt `groups` die Felder `title`, `body` (Markdown, höchstens 100.000 Zeichen), `slug` (`a-z`, `0-9`, Bindestriche, höchstens 64 Zeichen) und `is_public`; der Kunde ist optional. Die Felder gibt es nur bei Textdokumenten (sonst `422`), `is_public` braucht einen `slug` (`422`), Gruppen mit Positionen oder Überschriften sind `422`. Formatfehler sind `422`; ein öffentlicher Text mit Kunde ist das Issue `public_with_customer` an `document.is_public` und verhindert das Abschließen, ebenso ein leerer `title` oder `body` (`document.title`, `document.body`). Das Dokument eines abgeschlossenen öffentlichen Textes ohne Kunde hat `public_url` (diese Version: `/legal/<slug>/<number>`) und `public_latest_url` (neueste Version: `/legal/<slug>`), sonst sind beide `null`; die Routen brauchen kein Token (siehe [Textdokumente](/de/text-documents#offentlicher-link)). Angebote und Auftragsbestätigungen nehmen `attachments`, eine Liste von höchstens 10 Kurznamen (jeder einmal, `a-z`, `0-9`, Bindestriche; bei anderen Typen `422`); `GET /api/text-documents/slugs` listet, was genannt werden kann (neueste abgeschlossene Version jedes Kurznamens, nie ein Text mit Kunde). Ein Kurzname ohne solchen Text ist das Issue `attachment_missing` an `document.attachments.<Index>` und verhindert das Abschließen. Im Dokument hält `attachments` bei einem Entwurf die Kurznamen und bei einem abgeschlossenen die eingefrorenen Versionen `{slug, document_id, number, title, is_public, sha256}`; die Dokumenttypen (`GET|PATCH /api/document-types/{type}`) haben `attachments` als Vorgabe neuer Angebote und Auftragsbestätigungen. Beim Abschließen bekommen sie eine Nummer `T-…` und den Status `closed`; sie lassen sich duplizieren, Entwürfe löschen, aber nie umwandeln oder stornieren (`409` `conversion`).

Der Filter `status` von `GET /api/documents` kennt zusätzlich `overdue`: offene Rechnungen, deren Fälligkeit überschritten ist. Überfällig ist kein eigener Status; Dokumente tragen ihn nie.

## Der Hauptablauf mit curl

```bash
H=(-H "Authorization: Bearer $OPENBILL_TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json')

# ein Kunde
CUSTOMER=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/customers" -d '{
  "name": "Hafenkontor Lindqvist GmbH", "street": "Kaistraße 4", "zip": "20457", "city": "Hamburg", "country": "DE"
}' | jq -r .id)

UNIT=$(curl -s "${H[@]}" "$OPENBILL_URL/api/units" | jq -r '.[] | select(.code=="HUR") | .id')
VAT=$(curl -s "${H[@]}" "$OPENBILL_URL/api/tax-rates" | jq -r '.[] | select(.percent=="19.00") | .id')

# ein Angebot mit einer Gruppe
OFFER=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents" -d "{
  \"type\": \"offer\", \"customer_id\": \"$CUSTOMER\",
  \"groups\": [{\"title\": \"Workshop\", \"positions\": [
    {\"kind\": \"item\", \"title\": \"Discovery-Workshop\", \"quantity\": \"8\", \"unit_price\": \"120\", \"unit_id\": \"$UNIT\", \"tax_rate_id\": \"$VAT\"}
  ]}]
}" | jq -r .id)

# abschließen, annehmen, in eine Rechnung umwandeln
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/finalize" | jq -r .number
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/status" -d '{"status": "accepted"}' > /dev/null
INVOICE=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/convert" -d '{"type": "invoice"}' | jq -r .id)

# was fehlt noch? (leere Liste = bereit)
curl -s "${H[@]}" "$OPENBILL_URL/api/documents/$INVOICE" | jq .issues

# Rechnung abschließen, PDF laden, als bezahlt markieren
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/finalize" | jq -r .number
curl -s -H "Authorization: Bearer $OPENBILL_TOKEN" -o rechnung.pdf "$OPENBILL_URL/api/documents/$INVOICE/pdf"
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/status" -d '{"status": "paid"}' > /dev/null

# stornieren: legt den Storno-Entwurf an (alle Positionen negiert; für ein Teilstorno verringern),
# sein Abschluss storniert die Rechnung, sobald nichts mehr von ihr übrig ist
CANCELLATION=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/cancel" | jq -r .id)
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$CANCELLATION/finalize" | jq -r .status
```

## Entwürfe speichern

`PATCH /api/documents/{id}` speichert einen Entwurf und antwortet mit den neuen Summen und offenen Punkten – genau das nutzt das automatische Speichern im Editor. Der Body nimmt `date`, `customer_id`, `contact_id`, `service_date`, `service_date_end`, `due_date`, `valid_until`, `intro`, `closing`, `template_id`, `locale`, `custom` und `groups`:

```json
{
  "groups": [
    {"id": "01J…", "title": "Workshop", "positions": [
      {"id": "01J…", "kind": "item", "title": "Discovery-Workshop", "description": "", "quantity": "8",
       "unit_price": "120", "discount_type": "percent", "discount_value": "10",
       "unit_id": "01J…", "tax_rate_id": "01J…", "custom": {"ticket": "OPS-12"}}
    ]},
    {"title": null, "positions": [{"kind": "text", "title": "Reisekosten werden gesondert berechnet."}]}
  ]
}
```

Eine Gruppe mit `"title": null` enthält lose Positionen (ohne Überschrift und Zwischensumme). `kind` ist `item`, `text` oder `optional` (nur in Angeboten). Ein abgeschlossenes Dokument antwortet mit `409 document_locked`.

Der Rabatt einer Position ist `discount_type` (`percent` oder `amount`; `null` oder weggelassen: keiner) mit `discount_value` als String mit höchstens zwei Nachkommastellen: `"10"` zieht 10 % vom Zeilenbetrag ab, `"100"` macht die Zeile kostenlos, `{"discount_type": "amount", "discount_value": "50.00"}` zieht 50 Euro ab. Ein Prozentsatz über 100, ein negativer Wert oder ein Typ ohne Wert wird mit `422` an `groups.<g>.positions.<p>.discount_value` beantwortet; ein fester Betrag über dem Zeilenbetrag ist ein Issue (`discount_exceeds_line` an `positions.<id>.discount`), das das Abschließen verhindert. Textzeilen behalten nie einen Rabatt. In `totals.lines` hat jede Position `before_discount` (Menge × Einzelpreis), `discount` und `net` (= `before_discount` − `discount`); der Rabatt hat das Vorzeichen der Zeile, im Storno ist er also negativ.

## Wiederkehrende Dokumente

Ein wiederkehrendes Dokument ist ein Plan, der aus seiner Vorlage zu festen Terminen normale Entwürfe erzeugt. `POST /api/recurring-documents` legt einen Plan entweder mit einer neuen Vorlage an (`type`: `offer`, `confirmation`, `invoice` oder `text`; `customer_id` optional) oder als Kopie eines beliebigen Dokuments außer einem Storno (`from_document_id`, auch einer anderen Vorlage), dazu die Plan-Felder:

```json
{"name": "Monitoring", "type": "invoice", "customer_id": "01J…",
 "interval_months": 1, "timing": "advance", "start_on": "2026-12-01", "end_on": null}
```

`interval_months` ist 1–24, `timing` ist `advance` (vorschüssig: der Zeitraum beginnt am Termin) oder `arrears` (nachträglich: der Zeitraum endet am Tag vor dem Termin), `end_on` ist der letzte mögliche Termin (inklusive). Die Antwort (auch von `GET`) enthält zusätzlich `template_document_id`, `type` und `customer` (`{id, number, name}`) der Vorlage, `next_run_on` (`null`: beendet), `paused`, `last_run_at`, `last_error`, `generated_count` und `next_runs`: die nächsten drei Termine mit ihrem Zeitraum (`{run_on, period_start, period_end}`).

Die Vorlage ist ein ausgeblendetes Dokument: Sie erscheint nie in `GET /api/documents` und lässt sich nicht abschließen. Ihren Inhalt (Kunde, Texte, Positionen, Platzhalter `{month}`, `{year}`, `{period}`) liest und ändert man mit `GET|PATCH /api/documents/{template_document_id}`; `DELETE` dort antwortet mit `409 template_delete_via_plan`.

- `PATCH /api/recurring-documents/{id}` ändert `name` und `end_on` jederzeit, `start_on`, `interval_months` und `timing` nur, bis der erste Entwurf erzeugt ist, danach `409 recurring_schedule_locked`.
- `POST …/{id}/pause` und `…/resume`: Ein fortgesetzter Plan macht mit dem ersten Termin ab heute weiter, pausierte Zeiträume werden nicht nachgeholt.
- `POST …/{id}/generate` erzeugt den Entwurf zu `next_run_on` sofort (auch einen künftigen), rückt den Plan zum nächsten Termin weiter und antwortet mit `201` und dem neuen Dokument. Ein pausierter oder beendeter Plan antwortet mit `409 recurring_inactive`.
- `DELETE /api/recurring-documents/{id}` löscht den Plan und seine Vorlage; erzeugte Dokumente bleiben. Danach antwortet der Plan mit `404`.

## Vorschau

`POST /api/render` rendert ein gespeichertes Dokument, ungespeicherte Änderungen eines Entwurfs (`draft`, gleicher Body wie bei `PATCH`) oder Beispieldaten (`scenario`), optional mit ungespeicherten Template-Teilen (`template`). Die Antwort enthält `header`, `body`, `footer` (vollständige HTML-Dokumente), `paper`, `totals`, `issues` und `errors`. Fehler im Template sind kein HTTP-Fehler: Sie stehen mit Bereich, Datei und Zeile in `errors`, die Anfrage antwortet trotzdem mit `200`.

```bash
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/render" -d '{"scenario": "long_invoice", "locale": "de"}' | jq .errors
```

`GET /api/documents/{id}/mail-preview` rendert den [Mailtext](/de/documents#mailtext) eines Dokuments so, wie er gespeichert ist (nichts wird gespeichert oder verschickt; Leserechte reichen). Die Antwort: `subject` und `body` als reiner Text, `errors` (`[{path, line, message}]`, Pfad `mail_subject` oder `mail_body`; der fehlerhafte Teil ist leer), `to` (vorgeschlagene Empfänger: die aktuelle E-Mail des Ansprechpartners des Dokuments, sonst des Kunden, sonst die aus dem Snapshot), `reply_to`, `attachments` (`[{filename, kind}]`, `kind` `pdf`, `xml` oder `attachment`), `can_send` und `reason`. Entwürfe bekommen nur Betreff und Text (`reason` `document_not_finalized`); bei abgeschlossenen Dokumenten ist `can_send` `true` und `reason` `null`, oder `reason` ist `mail_not_configured`, `mail_reply_to_missing` oder `mail_render_failed`. Textdokumente antworten mit `409` `document_type_not_sendable`. Dokumente nehmen `mail_subject` (höchstens 255 Zeichen) und `mail_body` (höchstens 20.000) wie die anderen Entwurfsfelder (`422` bei Textdokumenten), Dokumenttypen `mail_subject` und `default_mail_block_id` (ein Textbaustein mit `kind` `mail`), die Organisation `mail_reply_to`.

`GET /api/render/sources` listet die Beispielszenarien und die letzten Dokumente, `GET /api/render/schema` die Felder, die ein Template je Ebene nutzen kann (`?document_type=invoice` filtert die eigenen Felder).

## E-Mail

`POST /api/documents/{id}/send` verschickt ein abgeschlossenes Angebot, eine Auftragsbestätigung, Rechnung oder Stornorechnung (siehe [E-Mail](/de/email)). Tokens brauchen `api:write` **und** `documents:send`; die Sitzung der App darf immer senden. Alle Felder sind optional:

```bash
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$ID/send" -d '{"to": ["ida@example.com"], "bcc_self": true}'
```

- `to`: 1 bis 10 Adressen. Ohne Angabe: die aktuelle E-Mail-Adresse des Ansprechpartners des Dokuments, sonst des Kunden, sonst die aus dem Snapshot (`422` an `to`, wenn es keine gibt). **Tokens** dürfen nur die E-Mail-Adresse des Kunden des Dokuments, eines seiner (nicht gelöschten) Kontakte oder die Antwortadresse nennen; alles andere ist `422` `recipient_not_allowed` mit dem Pfad `to.<Index>`.
- `subject`, `body`: Betreff und Text nur für diese E-Mail (Liquid, gleiche Grenzen wie `mail_subject`/`mail_body`); das Dokument behält seine eigenen.
- `bcc_self`: Blindkopie an die Antwortadresse.

Die Antwort ist `202` mit der neuen Zeile des E-Mail-Logs, Status `queued`; der Queue-Worker verschickt sie. Ablehnungen: `409` `document_not_finalized`, `document_type_not_sendable`, `mail_not_configured`, `mail_reply_to_missing`; `422` `mail_render_failed` mit `errors`.

Eine E-Mail (`GET /api/mails/{id}`) hat `kind` (`document`, `test`), `status` (`queued`, `sent`, `failed`), `document` (Kurzform), `from`, `from_name`, `to`, `bcc`, `reply_to`, `subject`, `body`, `attachments` (`filename`, `kind` `pdf`/`xml`/`attachment`, `document_id`, `sha256`), `attempts` (`at`, `error` je gescheitertem Versuch), `error`, `message_id`, `server_response`, `eml_sha256`, `eml_url`, `retry_of_id`, `actor_type`, `user_id`, `sent_at`. Das Log lesen braucht `api:read`. `GET /api/mails/{id}/eml` lädt die E-Mail so herunter, wie sie gesendet wurde (`message/rfc822`, `409` `no_eml`, wenn keine abgelegt ist). `POST /api/mails/{id}/retry` sendet eine fehlgeschlagene Dokument-E-Mail als neue Zeile erneut (`202`, gleiche Rechte und Empfängerregel; sonst `409` `mail_not_failed`). Dokumente haben `last_sent_at`, und `GET /api/documents/{id}` nennt ihre `mails` in Kurzform. `POST /api/organization/test-mail` (nur Sitzung der App) schickt sofort eine Testmail an die Antwortadresse: `201` mit der Zeile oder `503` `mail_send_failed` mit dem Fehler (die Zeile bleibt als `failed` im Log).

## Templates

`PUT /api/templates/{id}/files` schreibt die mitgeschickten Teile eines importierten Templates – so arbeitet `push` im Toolkit:

```json
{
  "header": "…", "body": "…", "footer": "…", "css": "…",
  "manifest": {"name": "Fjord", "version": "1.1.0"},
  "assets": {"assets/logo.svg": "<base64>"}
}
```

`assets` ist, wenn mitgeschickt, die vollständige Liste. Mitgelieferte Templates (Klar, Kante, Leise) sind schreibgeschützt: `409 template_built_in`. `GET /api/templates/{id}/package` lädt das Template als Paket-ZIP, `POST /api/templates` importiert eines (`-F package=@template.zip`).

## Downloads für andere Programme

Der MCP-Server gibt signierte Download-Links für PDF und XML aus. Sie funktionieren 15 Minuten ohne Token; danach oder verändert antworten sie mit `403`. Ein abgeschlossenes Dokument liefert seine Archivdatei. Ein Entwurf wird live mit Wasserzeichen gerendert. Sein Link ist an den Inhalt des Entwurfs gebunden (Felder, Texte, Kunde und Ansprechpartner, Template-Wahl, Gruppen und Positionen in ihrer Reihenfolge): Nach jeder Änderung daran antwortet er mit `403`, dann einen neuen Link anfordern. Stammdaten werden live gelesen, eine geänderte Kundenadresse oder ein geändertes Template erscheint also auch über einen Entwurfs-Link. Nach dem Abschließen liefert der Link die Archivdatei.

## Grenzen

600 Anfragen pro Minute je Token (ohne Token je IP). Darüber antwortet die API mit `429` und `Retry-After`.
