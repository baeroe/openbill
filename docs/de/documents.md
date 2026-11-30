# Dokumente

openbill kennt fünf Dokumenttypen. Jeder durchläuft wenige Status; beim Abschließen bekommt er eine Nummer und wird gesperrt.

| Typ | Status |
|---|---|
| Angebot | Entwurf → Offen → Angenommen / Abgelehnt |
| Auftragsbestätigung | Entwurf → Offen → Erledigt |
| Rechnung | Entwurf → Offen → Bezahlt; Storniert (durch ein Storno, das den Rest abdeckt) |
| Storno | Entwurf → Abgeschlossen |
| Textdokument | Entwurf → Abgeschlossen |

„Überfällig“ ist kein Status: Eine offene Rechnung, deren Fälligkeit vorbei ist, wird als überfällig angezeigt.

## Entwürfe

Ein neuer Entwurf übernimmt die Vorgaben seines Dokumenttyps: Einleitung und Schlusstext aus Textbausteinen, Template, Zahlungsziel (Rechnung: Fälligkeit = Datum + Zahlungsziel, Leistungsdatum = Datum), Gültigkeit (Angebot: gültig bis = Datum + Gültigkeit), den Standard-Ansprechpartner des Kunden und die Standardwerte eigener Felder. Ein Entwurf lässt sich frei ändern. Positionen stehen in Gruppen mit Titel und Zwischensumme; Positionen ohne Gruppe stehen in einer Gruppe ohne Titel.

Positionsarten:

- **Leistung** – Menge × Einzelpreis, zählt zur Summe.
- **Textzeile** – eine Zeile ohne Betrag.
- **Optional** – nur in Angeboten; mit Preis angezeigt, aber nicht Teil der Summe.

Leistungen und optionale Leistungen können einen **Rabatt** haben: einen Prozentsatz vom Zeilenbetrag (0 bis 100 %; 100 % macht die Zeile kostenlos) oder einen festen Betrag in Euro (höchstens der Zeilenbetrag). Die Zeilensumme ist Menge × Einzelpreis, auf Cent gerundet, minus Rabatt; ein Rabatt in Prozent wird ebenfalls auf Cent gerundet. Ein fester Betrag, der größer als die Zeile ist, steht in der Prüfung und verhindert das Abschließen (Menge oder Preis können sich beim Bearbeiten ja noch ändern). Umwandeln und Duplizieren übernehmen den Rabatt, ein Storno spiegelt ihn und schreibt so genau das gut, was die Rechnungszeile berechnet hat. Ein Rabatt als eigene Position mit negativem Preis funktioniert weiter wie bisher.

Beträge und Mengen sind exakte Dezimalzahlen. Über die API werden sie als Text mit Punkt geschickt (`"12.50"`); Zahlen wie `12.5` oder `"12,5"` werden mit einer Meldung zum Feld abgelehnt. Mengen und Einzelpreise haben höchstens 11 Stellen vor dem Punkt (und 4 danach); Zeilen-, Gruppen- und Dokumentsummen dürfen höchstens 9.999.999.999.999,99 betragen. Größere Werte werden mit einer Meldung an der Position (bzw. den Positionen) abgelehnt statt gespeichert.

## Mailtext

Angebote, Auftragsbestätigungen, Rechnungen und Stornos tragen **Betreff** und **Text** der E-Mail, mit der sie verschickt werden (Versand: siehe [E-Mail](/de/email)). Ein neuer Entwurf übernimmt die Vorgaben seines Dokumenttyps: das Betreff-Feld und den Textbaustein der Art *E-Mail* (siehe [Einstellungen](/de/settings#dokumenttypen)). Duplizieren kopiert den Mailtext, Umwandeln (z. B. Angebot → Auftragsbestätigung) startet mit den Vorgaben des neuen Typs, und [wiederkehrende Dokumente](/de/recurring-documents#platzhalter) ersetzen darin `{month}`, `{year}` und `{period}`. Wie alles andere ist der Mailtext nach dem Abschließen gesperrt.

Hat ein Dokument keinen eigenen Betreff oder Text, gilt die Vorgabe seines Dokumenttyps, ohne sie ein mitgelieferter Text in der Dokumentsprache: Anrede mit dem Namen des Ansprechpartners, Nummer, bei Rechnungen Betrag und Fälligkeit, Gruß mit dem Namen deiner Organisation.

Betreff und Text sind reiner Text mit denselben Liquid-Platzhaltern wie Templates und Textbausteine. Sie werden beim Rendern der Mail aus den Daten des Dokuments gefüllt (abgeschlossen: aus seinem Snapshot). Nichts wird für HTML escaped: `Müller & Söhne` bleibt `Müller & Söhne`. Der Betreff wird zu einer Zeile mit höchstens 255 Zeichen.

::: v-pre
```liquid
Rechnung {{ document.number }} von {{ org.name }}
```

```liquid
{% if contact.full_name != blank %}Guten Tag {{ contact.full_name }},{% else %}Guten Tag,{% endif %}

anbei erhalten Sie unsere Rechnung {{ document.number }} über {{ document.gross_total | money }}.
Bitte zahlen Sie bis zum {{ document.due_date | date }}.

Viele Grüße
{{ org.name }}
```
:::

`GET /api/documents/{id}/mail-preview` zeigt die gerenderte Mail und Liquid-Fehler mit Feld und Zeile (siehe [REST-API](/de/api#vorschau)); `POST /api/documents/{id}/send` verschickt ein abgeschlossenes Dokument, ein Liquid-Fehler antwortet dann mit `422` mit Feld und Zeile. Textdokumente werden nie verschickt und haben keinen Mailtext.

## Textdokumente

Ein **Textdokument** (Typ `text`) ist für AGB, Leistungsbeschreibungen und kleine Verträge: ein Titel und ein Text in Markdown (höchstens 100.000 Zeichen), das übliche Datum und die eigenen Felder der Dokumentebene, optional ein Kunde. Es hat keine Positionen, keine Steuer und keine Summen und zählt deshalb nie in der Übersicht, den Summen der Dokumentliste, „offen“ oder „überfällig“; umwandeln oder stornieren lässt es sich nicht.

- **Kurzname und öffentlich:** Ein Textdokument kann einen Kurznamen (`slug`: Kleinbuchstaben, Ziffern und Bindestriche, z. B. `agb`) tragen, den alle Versionen eines Textes teilen, und das Kennzeichen **öffentlich**. Ein öffentlicher Text braucht einen Kurznamen und keinen Kunden; ein öffentlicher Text mit Kunde wird von der Prüfung gemeldet (`public_with_customer`) und verhindert das Abschließen.
- **Prüfung:** Datum, Titel und Text dürfen nicht leer sein, Pflicht-Eigenfelder der Dokumentebene müssen gefüllt sein. Regeln zu Kunde, Steuer oder Organisation gibt es nicht.
- **Abschließen:** wie beim Storno: Nummer `T-{YYYY}-{0000}`, Status `abgeschlossen`, Snapshot mit Titel, Text, Kurzname und Öffentlich-Kennzeichen, PDF im Archiv. Danach ist alles gesperrt. Eine neue Version ist eine Kopie: duplizieren, ändern, abschließen.

## Steuern und Summen

Summen entstehen je Steuersatz (Netto, Steuer, Brutto) und für das ganze Dokument; die Steuer je Satz wird einmal kaufmännisch auf Cent gerundet.

- **Kleinunternehmer (§ 19 UStG):** keine Umsatzsteuer auf Positionen (Kategorie E), der Pflichthinweis wird automatisch gesetzt.
- **EU-Kunde mit Reverse Charge:** keine Umsatzsteuer (Kategorie AE), der Reverse-Charge-Hinweis wird gesetzt.
- **Kunde im Drittland:** keine Umsatzsteuer (Kategorie G), der Ausfuhrhinweis wird gesetzt.

Gesetzliche Hinweise stehen in der Sprache des Dokuments.

Ein Storno rechnet immer mit der Steuer der Rechnung, die es storniert, so wie sie beim Abschließen der Rechnung eingefroren wurde: Kleinunternehmer-Status, Steuerbehandlung, Leistungsart und Kundenart des Kunden sowie Prozentsatz und Kategorie der Steuersätze der Rechnung. Was sich seitdem geändert hat – Wechsel zur Regelbesteuerung, ein Kunde jetzt mit Reverse Charge, ein geänderter Steuersatz –, ändert das Storno nicht, weder seine Summen noch seine E-Rechnung. Steuersätze, die die Rechnung nicht kannte (später angelegt), zählen mit ihren aktuellen Werten.

## Abschließen

Abschließen macht aus einem Entwurf ein offenes Dokument (ein Storno wird abgeschlossen). In einem Schritt

1. prüft openbill das Prüfprofil des Dokumenttyps (siehe unten) und bricht mit einer Liste der fehlenden Angaben ab,
2. vergibt die nächste Nummer aus dem Nummernkreis,
3. friert die Stammdaten ein, die das Dokument nutzt (Organisation, Kunde, Ansprechpartner, Steuersätze, Einheiten, Template, Felddefinitionen und die Texte der gesetzlichen Hinweise),
4. speichert die Summen,
5. rendert das PDF mit dem Template des Dokuments und archiviert es; E-Rechnungen bekommen dazu die XML nach EN 16931, eingebettet in ein PDF/A-3b (siehe [E-Rechnung](/de/e-invoice)).

Scheitert ein Schritt – auch ein Template-Fehler oder ein PDF-Dienst, der nicht antwortet –, ändert sich nichts: Das Dokument bleibt Entwurf und die Nummer bleibt frei.

Danach ist das Dokument **gesperrt**. Nur Status, Zahlungsdatum und der Verweis auf das Storno können sich noch ändern. Spätere Änderungen an Kunden, Steuersätzen, Einheiten, Templates oder eigenen Feldern wirken nicht mehr, weil das Dokument aus seinen eingefrorenen Stammdaten angezeigt und berechnet wird. Eine Rechnung korrigierst du mit einem Storno und einer neuen Rechnung.

Downloads eines abgeschlossenen Dokuments liefern immer das archivierte PDF (und die XML), geprüft gegen die beim Archivieren gespeicherte SHA-256-Prüfsumme. Auch ein Entwurf lässt sich herunterladen: Sein PDF wird frisch gerendert, auf jeder Seite als „Entwurf“ markiert und nicht archiviert. Wie Dokumente gerendert werden, steht unter [Templates](/de/templates).

Die Sperre sichert auch die Datenbank ab: Schreibzugriffe, die ein abgeschlossenes Dokument, seine Gruppen oder Positionen ändern, und jede Änderung an eingefrorenen Stammdaten oder archivierten Dateien werden abgelehnt, egal auf welchem Weg sie kommen. Ein abgeschlossenes Dokument wird nie wieder zum Entwurf.

### Prüfprofile

| Profil | Prüft |
|---|---|
| Basis | Datum, Kunde, mindestens eine Leistung, Bezeichnung, Steuersatz (außer bei Kleinunternehmern) und Einheit jeder Leistung, eigene Pflichtfelder |
| E-Rechnung (EN 16931) | alles aus Basis, dazu Name, vollständige Adresse, USt-ID oder Steuernummer, USt-ID oder Registernummer (bei Regelbesteuerung ist bei Reverse Charge und Ausfuhr von Waren die USt-ID Pflicht, bei Dienstleistungen an Kunden außerhalb der EU die Registernummer) und IBAN der Organisation, vollständige Kundenadresse, USt-ID des Kunden bei Reverse Charge, Leistungsdatum, Fälligkeit (Rechnungen), einen Einheiten-Code je Einheit und keine Menge 0 |

Das E-Rechnungs-Profil ist nur für Rechnungen und Stornos wählbar.

## Dokumentkette

Dokumente lassen sich entlang der Kette umwandeln:

- ein **angenommenes** Angebot → Auftragsbestätigung oder Rechnung,
- eine Auftragsbestätigung (kein Entwurf) → Rechnung,
- eine offene oder bezahlte Rechnung → Storno.

Das neue Dokument ist ein Entwurf mit Kunde, Ansprechpartner, Gruppen, Positionen und Texten der Quelle. Optionale Positionen fallen weg, danach leere Gruppen ebenfalls. Werte eigener Felder wandern mit, wenn das Feld auch für den Zieltyp gilt; andere Werte fallen weg und werden gemeldet. Jedes Dokument kennt seine Quelle, und eine Rechnung kennt das Storno, das sie storniert hat.

Ein Storno übernimmt die Positionen seiner Rechnung mit negativen Mengen. Eine Rechnung hat höchstens einen Storno-**Entwurf** zugleich; ein zweiter Versuch liefert ihn. Ein Storno gehört immer zum Kunden seiner Rechnung; der Kunde lässt sich nicht ändern.

Ein Storno muss einen Betrag gutschreiben (seine Summe liegt unter 0), und höchstens so viel, wie von der Rechnung noch übrig ist: die Rechnungssumme abzüglich früher abgeschlossener Stornos. Sonst zeigt der Editor das als fehlende Angabe, und das Abschließen bricht ab (`cancellation_not_credit`, `cancellation_exceeds_invoice`). Um nur einen Teil einer Rechnung zu stornieren, verringerst du Positionen oder Mengen des Storno-Entwurfs vor dem Abschließen (**Teilstorno**):

- Ein Storno, das den Rest abdeckt, macht die Rechnung **storniert**; eine stornierte Rechnung lässt sich nicht mehr auf bezahlt setzen oder erneut stornieren.
- Ein Teilstorno lässt die Rechnung offen (oder bezahlt). Ab dann zählt sie mit dem, was von ihr übrig ist – in den Kennzahlen „offen“, „überfällig“ und „bezahlt“ (Monat/Jahr) der Übersicht, den offenen Beträgen der Kundenliste, der Dokumentliste („nach Storno …“) und ihrer Summe für offene oder überfällige Rechnungen –, und sie lässt sich weiter auf bezahlt setzen oder erneut stornieren, bis sie abgedeckt ist.

Duplizieren legt einen neuen Entwurf mit heutigem Datum an, ohne Nummer und ohne Kette. Stornos lassen sich nicht duplizieren.

## Nummernkreise

Jeder Dokumenttyp hat einen eigenen Nummernkreis mit einem Muster:

| Platzhalter | Bedeutung |
|---|---|
| `{YYYY}` | Jahr des Dokumentdatums |
| `{YY}` | zweistelliges Jahr |
| `{MM}` | Monat |
| `{0000}` | laufende Nummer, aufgefüllt auf die Anzahl der Nullen |

Vorgaben: `Q-{YYYY}-{0000}` (Angebote), `OC-{YYYY}-{0000}` (Auftragsbestätigungen), `INV-{YYYY}-{0000}` (Rechnungen), `CN-{YYYY}-{0000}` (Stornos), jeweils jährlich zurückgesetzt.

- Mit **jährlichem Zurücksetzen** hat jedes Jahr einen eigenen Zähler; ein rückdatiertes Dokument bekommt die nächste Nummer seines Jahres. Das Muster muss dann `{YYYY}` oder `{YY}` enthalten.
- Nummern werden vergeben, während der Nummernkreis gesperrt ist; zwei gleichzeitig abgeschlossene Dokumente bekommen nie dieselbe Nummer.
- Gibt es eine Nummer schon (etwa nachdem Muster oder Zähler von Hand geändert wurden), wird sie übersprungen.

## Protokoll

Jede Änderung an einem Dokument wird mit Urheber (Benutzer, API-Token oder System; bei einem Token auch der zugehörige Benutzer, der auch nach dem Löschen des Tokens im Protokoll bleibt) protokolliert: angelegt, geändert, abgeschlossen, Status geändert, umgewandelt, storniert, dupliziert, gelöscht. Einträge gelöschter Entwürfe bleiben im Protokoll.

## In der App

### Übersicht

![Die Übersicht mit offenen Beträgen, was Aufmerksamkeit braucht, und zuletzt bearbeiteten Dokumenten](/screenshots/de/overview.png)

Nach dem Anmelden landest du auf der Übersicht. Vier Kennzahlen fassen das Geld zusammen: offene Rechnungen, wie viel davon überfällig ist, offene Angebote und was in diesem Monat bezahlt wurde (mit der Summe seit Jahresbeginn). Die Kennzahlen zu offenen Rechnungen und Angeboten öffnen die passend gefilterte Liste. **Braucht deine Aufmerksamkeit** zeigt zuerst überfällige Rechnungen, dann Dokumente, deren E-Mail fehlgeschlagen ist oder in der Warteschlange hängt (die Zeile öffnet den Eintrag im [E-Mail-Log](/de/email#e-mail-log)), dann offene Angebote, deren Gültigkeit in den nächsten sieben Tagen endet oder schon abgelaufen ist, dann Entwürfe: zuerst die aus einer [wiederkehrenden Vorlage](/de/recurring-documents) („Aus Vorlage erzeugt“), dann die übrigen. **Zuletzt bearbeitet** zeigt die sechs zuletzt geänderten Dokumente.

### Dokumentliste

![Die Dokumentliste mit Filtern nach Art, Status, Kunde und Datum](/screenshots/de/documents.png)

**Dokumente** zeigt alle Dokumente, die neuesten zuerst und nach Monaten gruppiert. Filtern lässt sich nach Art (jede Pille zeigt, wie viele Dokumente dieser Art unter den übrigen Filtern dazukommen), nach Status, Kunde und Dokumentdatum (von/bis), dazu eine Suche über Nummer und Kundennamen. Der Statusfilter kennt zusätzlich **Überfällig**: offene Rechnungen, deren Fälligkeit überschritten ist. Jeder Filter steht in der Adresse, zum Beispiel `/de/documents?type=invoice&status=overdue` oder `/de/documents?date_from=2026-01-01&date_to=2026-03-31`; eine gefilterte Liste lässt sich also als Lesezeichen speichern, weitergeben und mit dem Zurück-Knopf des Browsers wieder aufrufen. Die Liste lädt 50 Dokumente auf einmal (**Mehr laden**); die Zeile darunter zählt alle passenden Dokumente und summiert ihre Bruttobeträge. [Textdokumente](/de/text-documents) (Filter **Texte**) zeigen ohne Kunde ihren Titel und keinen Betrag und zählen nicht in der Summe.

### Neues Dokument

**Neues Dokument** in der Seitenleiste – oder die Taste **N** überall, solange du nicht in einem Feld tippst – öffnet einen Dialog: Art und Kunde wählen (den Kunden auch später), und openbill legt einen Entwurf mit den Vorgaben des Dokumenttyps an. Stornos entstehen hier nicht, sondern immer aus einer Rechnung. Ein [Textdokument](/de/text-documents) braucht keinen Kunden. Der neue Entwurf öffnet sich im Dokument-Editor.

### Dokument-Editor

![Der Editor eines Rechnungsentwurfs mit Positionsgruppen und Live-Vorschau](/screenshots/de/editor.png)

Jedes Dokument öffnet sich im Editor: links das Formular, rechts eine Live-Vorschau (auf schmalen Bildschirmen unter dem Formular). Die Vorschau zeigt die Seiten genau so, wie das PDF aussehen wird – openbill rendert Kopfzeile, Inhalt und Fußzeile auf dem Server mit dem Template des Dokuments und teilt sie im Browser nur in Seiten auf. **Bereiche** umrandet Kopfzeile, Inhalt und Fußzeile auf jeder Seite. Die Vorschau lässt sich aus- und wieder einblenden; die Wahl merkt sich dieser Browser.

- **Kopfdaten:** Kunde, Ansprechpartner (der Standard-Ansprechpartner des Kunden ist vorausgewählt), Datum, Gültig bis (Angebote), Leistungszeitraum (Rechnungen und Stornos), Fälligkeit (Rechnungen), Dokumentsprache und Template, dazu die eigenen Felder des Dokuments. Ein Storno behält immer den Kunden seiner Rechnung.
- **Positionen:** Positionen lassen sich in Gruppen ordnen, jede mit Zwischensumme. Gruppen und Positionen ziehst du am Griff – auch per Tastatur: Griff fokussieren, Leertaste, mit den Pfeiltasten bewegen, Leertaste. Eine Position ist eine Leistung, eine Textzeile oder in Angeboten eine optionale Leistung, die angezeigt, aber nicht mitgerechnet wird. Beim Tippen der Bezeichnung schlägt openbill Positionen aus früheren Dokumenten mit Preis, Einheit und Steuersatz vor. Zahlen gehen mit Komma oder Punkt (`12,5` oder `12.5`); ungültige Eingaben werden markiert und nicht gespeichert. **Rabatt hinzufügen** im Menü einer Position fügt darunter eine Rabattzeile ein: Wert, `%` oder `€` und der Zeilenbetrag, von dem er abgeht; das × entfernt ihn wieder. Das Entfernen einer Gruppe oder Position lässt sich in der eingeblendeten Meldung rückgängig machen.
- **Texte:** Einleitung und Schlusstext, frei getippt oder aus Textbausteinen eingefügt.
- **E-Mail:** Im Entwurf enthält der Abschnitt *E-Mail* Betreff und Text der E-Mail (siehe [Mailtext](#mailtext)); leere Felder nehmen die Vorgaben des Dokumenttyps. **Baustein einfügen** bietet Textbausteine der Art *E-Mail* zuerst an. Darunter zeigt openbill die E-Mail so, wie sie verschickt wird, gerendert aus dem gespeicherten Stand, oder den Liquid-Fehler mit Zeile.
- **Summen und Prüfung:** Netto, Umsatzsteuer je Satz, Gesamt, optionale Positionen und rechtliche Hinweise kommen vom Server, ebenso die Zeilen- und Gruppensummen. Die Prüfanzeige listet, was das Prüfprofil des Dokuments noch verlangt; ein Klick springt ins Feld. Punkte zum Kunden verlinken auf den Kunden, Punkte zur eigenen Organisation öffnen die Einstellungen der Organisation am richtigen Feld.
- **Speichern:** Änderungen speichert openbill kurz nach dem letzten Tastendruck von selbst; der Kopf zeigt *Ungespeichert*, *Speichert …* und *Gespeichert*. Beim Verlassen der Seite oder Schließen des Tabs wird vorher gespeichert. Auch Abmelden speichert vorher und schickt Löschungen ab, die noch auf ihre Rückgängig-Meldung warten, und wartet darauf zusammen höchstens drei Sekunden; eine Meldung sagt, dass du abgemeldet wirst. War deine Sitzung schon beendet, landest du einfach bei der Anmeldung. Scheitert das Abmelden (etwa ohne Verbindung oder ohne Antwort binnen zehn Sekunden), bleibst du angemeldet, Bearbeiten und Speichern laufen weiter, und eine Meldung sagt das. Scheitert das Speichern an der Verbindung, versucht openbill es selbst erneut (oder sofort mit **Erneut versuchen**); ungültige Eingaben werden am Feld markiert. Wurde das Dokument inzwischen woanders abgeschlossen oder gelöscht (anderer Tab, API oder MCP), hört der Editor auf zu speichern und sagt das. Bearbeiten zwei Personen gleichzeitig denselben Entwurf, überschreiben sie sich gegenseitig – der letzte Stand gewinnt. Ist deine Sitzung abgelaufen, behält openbill die Änderungen seit dem letzten Speichern in diesem Tab und schickt dich zur Anmeldung; öffnest du das Dokument danach wieder (als dieselbe Person, innerhalb eines Tages), sind sie wieder da und werden gespeichert. Wurde der Entwurf inzwischen geändert (etwa über die API), bleibt der neuere Stand, und eine Meldung sagt, dass deine Änderungen nicht übernommen wurden. Bekannte Grenzen: Wird der Tab geschlossen, während noch gespeichert wird, kann in seltenen Fällen das ältere Speichern zuletzt ankommen; sehr große Entwürfe (mehrere hundert Positionen) gehen beim Schließen des Tabs gar nicht mehr raus.
- **Aktionen:** **Abschließen** fragt nach und nennt die Nummer, die das Dokument bekommt; fehlen noch Pflichtangaben, springt es stattdessen zur ersten. Abgeschlossene Dokumente sind schreibgeschützt. Je nach Status kannst du ihn ändern (z. B. *Als angenommen markieren*, *Als bezahlt markieren*), ein Dokument entlang der Kette umwandeln, eine Rechnung stornieren, ein Dokument duplizieren, das PDF herunterladen (Entwürfe mit Wasserzeichen) und einen Entwurf löschen – mit **Rückgängig**, solange die Meldung zu sehen ist.
- **Senden:** Abgeschlossene Angebote, Auftragsbestätigungen, Rechnungen und Stornos haben den Knopf **Senden**. Der Dialog ist vorausgefüllt mit dem Empfänger (E-Mail-Adresse des Ansprechpartners, sonst des Kunden; mehrere Adressen mit Komma getrennt), dem gerenderten Betreff und Text und den Anhängen – dem archivierten PDF, dem XML einer E-Rechnung und den eingefrorenen Anlagen eines Angebots. **Kopie an mich** schickt eine Blindkopie an die Antwortadresse. Ein geänderter Betreff oder Text gilt nur für diese eine E-Mail. Ist der Versand nicht eingerichtet oder fehlt die Antwortadresse, ist **Senden** deaktiviert und die Karte **Versand** verlinkt die Einstellungen. Die Karte listet jede E-Mail des Dokuments mit Status (*Wartet*, *Verschickt*, *Fehlgeschlagen*), Empfängern, Zeit und letztem Fehler; sie aktualisiert sich selbst, solange eine E-Mail in der Warteschlange liegt. **Erneut senden** reiht eine fehlgeschlagene E-Mail mit demselben Inhalt noch einmal ein, eine verschickte bietet ihre `.eml` zum Herunterladen an, und **Im Log** öffnet den Eintrag im E-Mail-Log. Unter der Überschrift zeigt der Editor *Verschickt am … an …*. Details: [E-Mail](/de/email).

![Der Dialog zum Senden einer abgeschlossenen Rechnung, vorausgefüllt mit Empfänger, Betreff, Text und Anhängen](/screenshots/de/send-dialog.png)

![Die Karte Versand einer abgeschlossenen Rechnung mit einer verschickten E-Mail](/screenshots/de/mails-card.png)

- **Wiederkehrend:** **Weitere Aktionen → Als wiederkehrende Vorlage** (jedes Dokument außer einem Storno) macht aus einer Kopie des Dokuments die Vorlage eines [wiederkehrenden Dokuments](/de/recurring-documents). Der Editor einer Vorlage zeigt statt **Abschließen** die Karte **Wiederholung**; ein aus einer Vorlage erzeugter Entwurf nennt über dem Formular Vorlage und Zeitraum.
- **Kette und E-Rechnung:** Über dem Formular verbindet die Kette Angebot, Auftragsbestätigung, Rechnung und Storno, die zusammengehören. Mit dem E-Rechnungs-Profil zeigt der Tab **E-Rechnung** die XML einer abgeschlossenen Rechnung oder eines Stornos (kopieren oder herunterladen); bei Entwürfen erklärt er, dass die XML beim Abschließen entsteht.

### Kunden

![Ein Kunde mit Ansprechpartnern und eigenen Feldern](/screenshots/de/customer.png)

**Kunden** listet alle Kunden mit ihrem Standard-Ansprechpartner und dem, was offen ist: die Summe ihrer offenen Rechnungen, überfällige markiert. Die Suche geht über Name, Nummer und E-Mail.

Die Seite eines Kunden enthält die Stammdaten, die **Steuerbehandlung** (Inland; EU mit USt-ID, also Reverse Charge; Drittland), die **Kundenart** (Unternehmen oder Privatperson), bei Kunden außerhalb der EU die **Leistungsart**, die eigenen Felder des Kunden, die **Ansprechpartner** und seine Dokumente. Ansprechpartner bearbeitest du in einem Seitenpanel; einer davon ist der Standard, den neue Dokumente übernehmen. Alle Änderungen, auch die an Ansprechpartnern, speichert **Speichern** zusammen:

- Fehler stehen am betroffenen Feld (oder am Ansprechpartner), und gespeichert wird erst, wenn alles gültig ist.
- Leerzeichen am Anfang und Ende werden entfernt; eine leere Kundennummer bekommt die nächste Nummer aus dem Kunden-Nummernkreis ([Einstellungen](/de/settings#kunden)).
- Wer die Seite mit ungespeicherten Änderungen verlässt, wird vorher gefragt.
- Kunden mit abgeschlossenen Dokumenten lassen sich nicht löschen.

Die **Kundenart** sagt, ob der Kunde ein Unternehmen (Standard) oder eine Privatperson ist. Bei Kunden außerhalb der EU entscheiden **Leistungsart** und **Kundenart** über die Steuer: Dienstleistungen an Unternehmen sind im Inland nicht steuerbar (Kategorie `O`), Dienstleistungen an Privatpersonen behalten den normalen Satz, Waren sind steuerfreie Ausfuhren (`G`). Bestehende Drittland-Kunden wurden beim Einführen der Option auf Ware gesetzt, ihre Entwürfe behalten also die bisherige Behandlung.

### Templates, eigene Felder und Einstellungen

Templates, eigene Felder und Einstellungen haben eigene Seiten: siehe [Templates](/de/templates#template-editor), [Eigene Felder](/de/custom-fields) und [Einstellungen](/de/settings).

### Darstellung und Sprache

![Der Editor im dunklen Modus](/screenshots/de/editor-dark.png)

Das Kontomenü unten in der Seitenleiste schaltet zwischen hell, dunkel und der Systemeinstellung um (gemerkt pro Browser) und zwischen Englisch und Deutsch. Die Seitenleiste lässt sich auf Symbole einklappen; auf kleinen Bildschirmen öffnet sie der Menü-Knopf.

## Demo-Daten

Zum Entwickeln und Ausprobieren:

```bash
ddev artisan db:seed --class=DemoSeeder
```

Das **ersetzt alle Fachdaten** (Dokumente, Kunden, eigene Felder, Steuersätze, Einheiten, Textbausteine, Templates, Nummernkreise) durch die fiktive Firma Studio Nordlicht und ihre Kunden. Benutzerkonten bleiben.
