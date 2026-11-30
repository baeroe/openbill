# Wiederkehrende Dokumente

Rahmenverträge, Monitoring- und Wartungspauschalen laufen über Jahre. Ein **wiederkehrendes Dokument** erzeugt dieselbe Rechnung (oder dasselbe Angebot, dieselbe Auftragsbestätigung, dasselbe Textdokument) zu festen Terminen: openbill kopiert eine **Vorlage** in einen neuen **Entwurf**, setzt Datum und Leistungszeitraum, und du prüfst und schließt den Entwurf von Hand ab. Nichts wird automatisch abgeschlossen oder verschickt; den Entwurf kannst du noch ändern, zum Beispiel Mehrstunden zu einer Pauschale hinzufügen.

## Vorlage anlegen

Es gibt zwei Wege:

- **Wiederkehrend → Neue Vorlage:** Dokumenttyp wählen (Rechnung, Angebot, Auftragsbestätigung oder Textdokument, nie Storno), optional den Kunden und den Plan (siehe unten). Die Vorlage öffnet sich im Dokument-Editor; Texte und Positionen füllst du wie in jedem Entwurf.
- **Aus einem Dokument:** Im Editor jedes Dokuments außer einem Storno kopiert **Weitere Aktionen → Als wiederkehrende Vorlage** das Dokument (auch ein abgeschlossenes) mit Gruppen, Positionen, Rabatten und eigenen Feldern in eine neue Vorlage. Das Dokument selbst bleibt unverändert.

Die Vorlage ist ein ausgeblendetes Dokument: Sie erscheint nicht in der Dokumentliste, der Übersicht oder einer Summe, bekommt nie eine Nummer und wird nie abgeschlossen. Du bearbeitest sie im normalen Editor; Änderungen gelten für die ab dann erzeugten Entwürfe, nie für frühere.

Die Seite **Wiederkehrend** listet alle Pläne mit Kunde, Typ, Intervall, nächstem Termin, Zustand (aktiv, pausiert, beendet), letztem Fehler und der Zahl der erzeugten Dokumente. Filtern lässt sie sich nach Kunde; ein Klick auf einen Plan öffnet seine Vorlage.

![Die Seite Wiederkehrend mit dem monatlichen Plan Monitoring für Hafenkontor Lindqvist](/screenshots/de/recurring.png)

## Intervall und Zeitraum

Ein Plan hat:

- **Intervall:** alle 1 bis 24 Monate (das Formular bietet monatlich, alle 2 Monate, vierteljährlich, halbjährlich und jährlich).
- **Zeitraum** vorschüssig oder nachträglich. Er bestimmt, welchen Leistungszeitraum ein Entwurf abdeckt:
  - **Vorschüssig:** Der Zeitraum beginnt am Termin. Termin 1. Nov., monatlich → Zeitraum 1.–30. Nov.
  - **Nachträglich:** Der Zeitraum endet am Tag vor dem Termin. Termin 1. Dez., monatlich → Zeitraum 1.–30. Nov.
- **Erster Termin** (Start) und ein optionales **Ende**: Termine nach dem Ende entstehen nicht, danach ist der Plan beendet.

Die Termine zählen ab dem ersten Termin, der Monatstag wandert also nicht: Ein Plan ab dem 31. Jan. läuft am 28. Feb. (im Schaltjahr am 29.), 31. März, 30. Apr., 31. Mai … Jeder erzeugte Entwurf trägt das Datum des Tages, an dem er entsteht; sein Leistungszeitraum (`service_date` und `service_date_end`) ist der Zeitraum des Plans, Fälligkeit bzw. Gültigkeit folgen den Vorgaben des Dokumenttyps.

**Start, Intervall und Zeitraum sind nach dem ersten Lauf fest.** Sie später zu ändern, würde Lücken oder doppelte Zeiträume erzeugen. Für einen anderen Rhythmus setzt du am Plan ein Ende und legst aus der Vorlage einen neuen an (**Weitere Aktionen → Als wiederkehrende Vorlage** im Editor der Vorlage). Name und Ende lassen sich jederzeit ändern; wird ein beendeter Plan verlängert, geht er mit dem ersten Termin ab heute weiter.

## Platzhalter

Texte der Vorlage können Platzhalter enthalten. Im erzeugten Entwurf werden sie ersetzt, die Vorlage behält sie:

::: v-pre
| Platzhalter | Deutsch | Englisch |
|---|---|---|
| `{month}` | November (Monat des Zeitraumbeginns) | November |
| `{year}` | 2026 (Jahr des Zeitraumbeginns) | 2026 |
| `{period}` | 01.11.2026 – 30.11.2026 | Nov 1, 2026 – Nov 30, 2026 |
:::

::: v-pre
Die Sprache ist die Sprache des Dokuments. Platzhalter wirken in Einleitung und Schlusstext, Gruppentiteln, Bezeichnung und Beschreibung von Positionen, Titel und Text eines Textdokuments, [Betreff und Text der Mail](/de/documents#mailtext) und eigenen Feldern der Typen Text und langer Text. Andere Wörter in geschweiften Klammern bleiben stehen. Beispiel: Aus der Position `Monitoring {month} {year}` wird `Monitoring November 2026`. Liquid im Mailtext bleibt stehen: Aus `Monitoring {month} {year} – {{ document.number }}` wird `Monitoring November 2026 – {{ document.number }}`, die Nummer kommt beim Rendern der Mail dazu.
:::

## Die Karte „Wiederholung“

Der Editor einer Vorlage zeigt statt **Abschließen** die Karte **Wiederholung**: die Felder des Plans, die nächsten drei Termine mit ihrem Zeitraum und die zuletzt erzeugten Dokumente mit Link. Dort kannst du

- **Jetzt erzeugen:** erzeugt sofort den Entwurf des nächsten Termins, auch wenn er in der Zukunft liegt (etwa um eine Rechnung früher zu schicken). Der Plan rückt danach auf den folgenden Termin. Eine Meldung verlinkt den neuen Entwurf.
- **Pausieren** und **Fortsetzen:** Ein pausierter Plan erzeugt nichts. Fortsetzen geht mit dem ersten Termin ab heute weiter; **pausierte Zeiträume werden nicht nachgeholt**.
- **Plan löschen:** löscht nach einer Rückfrage Plan und Vorlage. Erzeugte Dokumente bleiben unverändert und zeigen „Vorlage gelöscht“.

![Der Editor der Vorlage Monitoring mit der Karte Wiederholung](/screenshots/de/recurring-template.png)

Ein erzeugter Entwurf zeigt über dem Formular einen Hinweis „Aus der Vorlage … für … erzeugt“ mit Link zur Vorlage.

## Nachholen

openbill erzeugt fällige Entwürfe einmal pro Stunde (Laravels Scheduler; er läuft im Docker-Image mit, siehe [Einrichtung](/de/setup)). War die Instanz eine Weile aus, **holt der nächste Lauf jeden verpassten Termin nach**, ein Entwurf je Zeitraum, jeder mit dem Datum des Tages, an dem er entsteht. Jeder Zeitraum bekommt höchstens einen Entwurf, auch wenn sich zwei Läufe des Schedulers überschneiden. Das ist der Unterschied zum Pausieren: Verpasste Termine werden nachgeholt, pausierte nicht.

Scheitert das Erzeugen (zum Beispiel, weil die Datenbank nicht erreichbar war), behält der Plan seinen nächsten Termin, der Fehler steht in der Liste und auf der Karte, und der nächste stündliche Lauf versucht es erneut.

## Zeitzone

„Heute“ ist das Datum in UTC. Ein Termin am 1. Dez. ist ab Mitternacht UTC fällig, in Berlin also ab 1:00 Uhr im Winter (2:00 Uhr im Sommer); der erste stündliche Lauf danach erzeugt den Entwurf.

## API und MCP

Pläne gibt es auch über die [REST-API](/de/api) (`/api/recurring-documents`) und als [MCP](/de/mcp)-Tools. Den Inhalt einer Vorlage liest und änderst du wie jeden Entwurf über ihre `template_document_id`.
