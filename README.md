# Filzmann Recruitment

## Staging-Kompatibilität

- Nextcloud 33 bis 35
- PHP 8.3 oder neuer innerhalb des von Nextcloud 33 bis 35 unterstützten Bereichs
- Laufzeitbasis: `localbase` und `flz_organization`; `orgsuite` ist ab zwei FLZ-Fachprodukten optional aktiv
- App-ID und Installationsordner: `flzrecruitment`

Für Entwicklung und Staging müssen `localbase` und `flz_organization`
aktiviert sein. Das Produktbundle `flz-product-flzrecruitment-<release>.tar.gz`
darf erst wieder ausgeliefert werden, wenn sein Installer beide Laufzeit-Apps
prüft und installiert; der heutige Installer deckt nur LocalBase ab.

`flzrecruitment` ist eine eigenständige Nextcloud-App für einen strukturierten,
nachvollziehbaren Bewerbungsprozess. Der vorhandene vertikale Ausschnitt
umfasst Stellen, Personen, Bewerbungen, versionierte Interviewvorlagen und
-instanzen, kontrollierte Bewerbungsstatus, Vertragsstammdaten,
bereichsgebundene Erstbegleitungen und einen ersten manuellen
Basisqualifikationsprozess. Hinzu kommt ein erster app-privater
Bewerbungsposteingang: bereits empfangene Website- oder freie Bewerbungs-Mails
werden duplikatfrei mit validierten PDF-Anhängen importiert, manuell einer
Bewerbung zugeordnet und anschließend im berechtigten Bewerbungsscope gelesen.
PDF-Unterlagen öffnen dort in einer großen Lightbox. Textstellen oder
grafische Bereiche lassen sich mit Vorerfahrung, Deutschniveau, Geburtsdatum,
Geburtsort oder dem freien Kommentar der Bewerbung verbinden. Herkunft und
Zielwert bleiben getrennt vom unveränderten Original nachvollziehbar.
Bewerbungen werden im ersten Workbench-Schnitt standardmäßig als nach Status
gruppierte Karten angezeigt, können alternativ als Tabelle geöffnet und nach
Text, Stelle sowie Status gefiltert werden. Neue Datensätze werden über
kontextbezogene Buttons in Dialog-Overlays angelegt.
Die Stellenanlage zeigt nach Wahl der Berufsgruppe nur fachlich passende
FLZ-Organisationsgruppen. Verantwortliche Personen werden per Suche
ausschließlich unter den Mitgliedern der ausgewählten Gruppen angeboten.
Für Assistenz-Stellen gilt die Basisqualifikation automatisch und immer; für
andere Berufsgruppen wird sie nicht angeboten.

Die Hauptnavigation hält die tägliche Recruiting-Arbeit bewusst knapp.
Interviewfragen und -vorlagen, Mailvorlagen, Bewerberpool-Grundkonfiguration
sowie Berechtigungen liegen
capability-abhängig gemeinsam unter `Einstellungen` und sind dort über eine
tastaturbedienbare Unter-Navigation erreichbar.
Systemweite Grundkonfigurationen liegen getrennt unter
`Nextcloud-Einstellungen → Verwaltung → Filzmann Recruitment`: Mail-Testmodus,
Lebenslaufextraktion und Bewerbungspostfächer (Eingang) für Kopano und
IMAP-Standard. Dieser Abschnitt ist ausschließlich für
Nextcloud-Admins sichtbar. Fachliche Rollen- und Berechtigungszuordnungen
liegen dagegen im Recruitment-Einstellungstab und werden ausschließlich durch
`Datenschutzbeauftragte` gepflegt.

Personalreferent*innen verwalten versionierte Mailvorlagen, Textblöcke und
ein- oder ausschaltbare Regeln je Statusübergang. Ein Statuswechsel erzeugt
gegebenenfalls nur einen bearbeitbaren Entwurf. Betreff, Text und Zieladresse
werden vor der ausdrücklichen Versandfreigabe nochmals geprüft; ursprüngliche,
freigegebene und im zentralen Testmodus tatsächlich verwendete Adresse bleiben
unterscheidbar. Versand ist sofort, zu einem freien Zukunftszeitpunkt oder am
kommenden Montag möglich und läuft über die Nextcloud-Mailkonfiguration.
Alle erlaubten Statusübergänge besitzen eine vorbereitete, zunächst
deaktivierte Standardregel. Eine Mailvorlage kann mehreren Übergängen
zugeordnet werden; insbesondere verwenden alle Rückzüge dieselbe gemeinsame
Vorlage. Die Verwaltung ist nach Ausgangsstatus gruppiert; Aktivierung,
Versandplanung und Vorlagenwahl liegen direkt an der jeweiligen Statuskante.
Ein kleiner Rich-Text-Editor unterstützt
Absätze, Hervorhebungen, Listen und sichere Links. Der Server bereinigt HTML
und erzeugt beim Versand zusätzlich eine Klartextalternative.

Im Bewerbungsprozess werden gewünschte Wochenstunden nur als unverbindlicher
Circa-Einzelwert oder Von-bis-Bereich geführt. Die Stelle ist die kanonische
Quelle für Vertragsdauer, Entgeltgruppe, ausgeschriebene und tarifliche
Vollzeitstunden, Urlaub sowie Arbeitsort (standardmäßig Berlin). Das
Arbeitszeitmodell wird daraus abgeleitet: Assistenz ist KAPOVAZ, alle anderen
Stellen werden als Festgehalt geführt. Ein frei erfasstes Gehalt und eine
Währung gehören nicht zur Bewerbungsakte. Karten können per Drag-and-drop
oder gleichwertiger Tastaturaktion ausschließlich in erlaubte Zielstati
verschoben werden. `Zurückgezogen` ist keine Kartenspalte, sondern eine
bestätigungspflichtige rote Abschlussaktion.

Das verbindliche Ziel ist ein durchgängiges, an einem Odoo-artigen
Bewerbermanagement orientiertes Verfahren: Postfacheingang und Zuordnung,
Karten- und Tabellenbearbeitung, konfigurierbare Prozessstati,
Stammdatenvorschläge aus Bewerbernachrichten und Unterlagen sowie temporär
aktivierbare Kurzfragebögen und Interviewaktivitäten. Die vollständige
[Funktions- und Prozessbeschreibung](docs/product-process.md) unterscheidet
den vorhandenen ersten Durchstich ausdrücklich vom geplanten Produktumfang.

Für Assistenz-Bewerber*innen gehört außerdem die Basisqualifikation zum
vorhandenen Prozess: Die ungefähr zehntägigen, etwa zwölfmal jährlich geplanten
Lehrgänge liegen vor der Einstellung und enden mit einer Bewertung. Eine
Zuordnung zu `BQ MM/YY` ist deshalb eine Vormerkung, aber noch keine
Einstellungsfreigabe. Die LoBu-Vertragserstellung beginnt erst mit
`approved_for_hire`; erst dann erhält LoBu die dafür bestimmte Projektion und
kann Bank-, Krankenkassen-, Steuer- und Sozialversicherungsdaten bearbeiten.
Personalreferent*innen verwalten die Durchläufe,
Zuordnungen und zunächst nur die einfachen Ergebnisse „geeignet“, „nicht
geeignet“, „abgebrochen“ und „nicht teilgenommen“.
Diese lokale BQ-Verwaltung ist eine Übergangslösung, bis die eigenständige
BQ-Planer-App über einen kleinen versionierten Vertrag angebunden ist.

Die Berechtigungen stammen aus dem öffentlichen V1-Organisationsvertrag von
`flz_organization`, den Recruitment erst nach Installations-,
Aktivierungs- und Versionsprüfung lazy auflöst. Die sechzehn operativen Rechte
sind davon getrennte app-eigene Fähigkeiten und standardmäßig `staff_hr`
zugeordnet. Weitere Organigrammrollen erhalten ohne ausdrückliche Zuordnung
keine Aktion. Vertretungen werden durch Personalreferat oder
`Datenschutzbeauftragte` nach fünfzehn delegierbaren Fähigkeiten sowie
globalem, Bereichs- oder Einzelbewerbungsscope konfiguriert. Die Verwaltung
weiterer Vertretungen ist selbst nicht delegierbar. Erstbegleitungen benötigen die EB-Rolle,
das getrennte Recht `Erstbegleitungsakte lesen`, denselben Bürobereich wie die
freigegebene Bewerbung und deren aktive Erstbegleitungsfreigabe.
Fehlende, deaktivierte, inkompatible, ungültige oder nicht verfügbare
Organisationsprovider erteilen keine dieser organisationsabgeleiteten Rechte;
unabhängige globale und einzelaktenbezogene Recruitment-Freigaben bleiben
davon unberührt.

Beim Upgrade wird die bisherige kombinierte Bestandsgruppe sicher der Rolle
Finanzen zugeordnet. Lohn-Mitarbeitende müssen durch die Administration
bewusst in die neue Organigramm-Lohn-Gruppe übernommen werden; Mitgliedschaften
werden wegen der sensiblen Vertragsstammdaten nicht automatisch kopiert.

Die App bleibt eigenständig installierbar. Ab zwei aktivierten FLZ-Fachprodukten
ersetzt OrgSuite den einzelnen Nextcloud-Einstieg durch das gemeinsame FLZ-Menü.

- **Menü**: Ohne aktive OrgSuite registriert die App ihren eigenen Hauptnavigationseintrag „Recruitment“ (id/app `flzrecruitment`, Order 84, Route `flzrecruitment.page.index`); bei aktiver OrgSuite entscheidet der öffentliche `SuiteMenuCapability`-Vertrag (verbindliche Fallback-Regel Simon 2026-12-01: eigener Eintrag auch bei `menu_enabled === false` oder wenn `flzrecruitment` in `menu_apps.flz` fehlt). Die Consumer-Regel liegt zentral im Kategorie-A-Modul `SuiteNavigation` aus dem app-lokalen Vendor-Bundle `flz_shared` 0.5.0 (`SuiteMenuReader` auf der öffentlichen `OCP\Capabilities\ICapabilitiesManager`-API); private Nextcloud-APIs werden nicht verwendet. Navigation erteilt keine Rechte.
Filzmann Recruitment ist Bestandteil des vollständigen Filzmann Nextcloud Plugins-Pakets und wird
zusätzlich als eigenes Produktpaket mit LocalBase, `flz_organization` und
OrgSuite gebaut.

## Lokale Entwicklung

In einer Nextcloud-Installation liegt der Einstieg unter
`/index.php/apps/flzrecruitment/`. Lokale Mount- und DDEV-Details werden nur im
internen Parent-Workspace gepflegt und sind kein Produktionsvertrag.

Schnelle Prüfungen:

```bash
php tests/run.php
node tests/run-js.mjs
```

Das committable Browser-Bundle `js/shared` (flz_shared
`@filzmann/shared-browser` 0.4.0, inkl. `api-client.js` und `tabs.js`) stellt
den HTTP-Transport bereit: `js/modules/api.js` nutzt
`shared.api.ApiClient`; `templates/index.php` und `templates/admin.php` laden
`shared/api-client` vor `modules/api`. Außerdem treibt `shared.ui.Tabs`
(`js/shared/tabs.js`) die dynamisch gerenderten Tablists in `js/main.js`
(Haupt-Tabs und Einstellungs-Tabs: Klick, ArrowLeft/ArrowRight/Home/End,
aria-selected/tabindex-Roving, Panel-Umschaltung über `aria-controls`);
`templates/index.php` lädt `shared/tabs` vor `main`, und `js/main.js` ruft
nach jedem Neu-Render einer Tablist `refresh()` auf.

Ein ausschließlich synthetischer, wiederholbarer Demo-Datensatz kann in einer
bewusst gewählten lokalen Demo- oder Abnahmeumgebung installiert werden:

```bash
php occ flzrecruitment:demo:seed
```

Die erste Demo-Stelle ist eine BQ-pflichtige Assistenz-Stelle. Der Seed legt
außerdem zwei neutralisierte Interviewvorlagen mit 10 Fragen für das
Telefoninterview und 13 Fragen für das Vorstellungsgespräch an. Jede dieser
Freitextfragen erhält drei aktive, inhaltlich passende Antwort-Bubbles für eine schnelle,
weiterhin editierbare Gesprächsdokumentation. Drei der vier
Demo-Bewerbungen tragen den Eingangskanal `email_import`; damit zeigt die
Oberfläche den vorgesehenen E-Mail-Regelprozess des realen Postfachadapters.
Der Befehl verwendet stabile
Demo-Kennungen und erzeugt bei Wiederholung keine Duplikate. Er darf nicht
ungeprüft in einer Produktivumgebung ausgeführt werden.

Alle vier Demo-Bewerbungen besitzen außerdem die Mail-Vorbelegung des
Vertragsbereichs: Anrede, gegebenenfalls Titel, private E-Mail,
Telefonnummer, geplanter Eintritt und Ort. Eine Wiederholung ergänzt nur noch
leere Felder und überschreibt keine bereits bearbeiteten Demo-Werte.

Der Bewerberpool ist als datenschutzgerechtes Rückstellungspaket integriert
und standardmäßig deaktiviert. Er speichert nur ein reduziertes Suchprofil,
verlangt einen referenzierten Einwilligungsnachweis und beendet Vorschläge bei
Widerruf oder Fristablauf automatisch. Vorschläge lösen weder Kontakt noch
Bewerbungsentscheidung aus.

Für den Posteingangs-Durchstich stehen zwei neutrale Originalmails mit je
einem synthetischen PDF bereit:

```bash
php occ flzrecruitment:inbox:seed
```

Der Befehl verwendet keine Zugangsdaten und ist idempotent. Originaltexte und
PDFs werden app-privat gespeichert; Dateipfade enthalten ausschließlich
Nachrichten-ID und Inhaltsfingerprint. Die Inline-Vorschau prüft den
gespeicherten Hash vor jeder Ausgabe und folgt dem Posteingangs- oder
Bewerbungsscope. PDF.js 6.2.108 wird dafür vollständig app-lokal geladen –
das dynamische Importieren und die Worker-/Font-/CMap-Konfiguration übernimmt
der zentrale flz_shared-Browser-Loader `js/shared/pdfjs-loader.js`
(`window.OCA.FlzRecruitment.Shared.pdfjs`).
Markierungen und Feldverknüpfungen bleiben außerhalb des Original-PDFs; das
Ergänzen erfordert `manage_documents` und das jeweilige Feldrecht. Bestehende
strukturierte Werte werden nicht still überschrieben, und der freie
Bewerbungskommentar wird ausschließlich ergänzt.

Der reale Postfacheingang ist über die Admin-Eingangskonfiguration angebunden:
Unter `Nextcloud-Einstellungen → Verwaltung → Filzmann Recruitment` lassen sich
Bewerbungspostfächer für **Kopano** und **IMAP-Standard** anlegen, per
Verbindungstest prüfen, manuell abrufen und löschen. Kopano und IMAP nutzen
denselben IMAP-Empfangsadapter über öffentliche Protokollschnittstellen; für
Kopano ist TLS erforderlich und eine Servervorgabe hinterlegbar. Passwörter
werden ICrypto-verschlüsselt mit sensitivem Flag in der AppConfig gespeichert
und erscheinen weder in der UI noch in Antworten oder Logs. Ein Hintergrundjob
ruft alle aktivierten Postfächer alle 15 Minuten ab und übergibt die Nachrichten
der bestehenden validierenden Inbox-Grenze (Duplikaterkennung über Message-ID
und Inhaltsfingerprint, Größenlimits, PDF-Validierung, private AppData-Ablage);
Abrufzustände und Fehlerklassen ohne Inhalte sind je Postfach sichtbar.

Der Posteingang wertet zeilenweise beschriftete Kontaktfelder des bestätigten
Website-Mailformulars sowie eine eindeutige E-Mail-Adresse in freien
Klartextmails als quellmarkierte Vorschläge aus. Textbasierte PDF-Lebensläufe
werden beim Import vollständig lokal über ein vorhandenes `pdftotext` oder
Ghostscript ausgelesen. Alternativ kann ein Empfangsadapter bereits
normalisierten Text übergeben. Name, Telefon, Wunschstunden, Verfügbarkeit,
Erfahrung, Deutschniveau und Wohnort werden konservativ nach bekannten
Stichworten mit ihrer Quelle vorgeschlagen. Bild-PDFs erhalten noch keine OCR.
Im Admin-Einstellungsbereich ist die lokale Stichworterkennung samt
verwendetem Laufzeitwerkzeug sichtbar; ein künftiges lokales Server-Modell
wird als noch nicht angebundene, deaktivierte Auswahl gezeigt. Es findet keine
Übertragung an KI-Dienste statt. Bei der bestätigten Zuordnung werden
Anrede, Titel, private E-Mail, Telefon, Eintrittsdatum und Ort ausschließlich
in bislang leere Vertragsfelder übernommen; bestehende Werte bleiben erhalten.

Poppler beziehungsweise Ghostscript sind optionale Betriebspakete und werden
weder von der App noch vom Produktinstaller installiert. Die App erkennt
`pdftotext` bevorzugt und `gs` ersatzweise ausschließlich über den `PATH` des
PHP-Laufzeitkontexts. Ohne dort ausführbares Werkzeug zeigt die Administration
„Nicht verfügbar“; Mail und Original-PDF werden weiterhin importiert, nur
PDF-basierte Feldvorschläge entfallen.
Der Vertragsbereich zeigt diese Daten zunächst kompakt und wechselt erst nach
einem Klick in den Bearbeitungsmodus.
Sichtbare E-Mail-Adressen öffnen über `mailto:` in einem neuen Browser-Tab das
registrierte Mailprogramm; der neue Kontext erhält keinen Zugriff auf das
Recruitment-Fenster.
Telefonnummern werden für `tel:` normalisiert und können dadurch unter anderem
an ein entsprechend eingerichtetes AGFEO Dashboard übergeben werden.

Fehlt ein beschrifteter Name, prüft der Extraktor in dieser Reihenfolge eine
explizite Selbstvorstellung im Mailtext, die Zeile nach einer üblichen
Grußformel, den Absender-Anzeigenamen und zuletzt klar getrennte Bestandteile
einer persönlichen Adresse wie `vorname.nachname@…`. Rollenadressen,
Ziffernfolgen und mehrdeutige Einzelwörter erzeugen keinen Namensvorschlag.

Architekturentscheidungen und bewusst noch nicht umgesetzte Integrationen
stehen in `docs/architecture.md`.

## Zeitlich begrenzter Admin-Vollzugriff

Ein Nextcloud-Administrationskonto erhält nicht automatisch Zugriff auf Bewerbungsakten. Mitglieder der Organigrammrolle `staff_hr` und der nativen Nextcloud-Gruppe `Datenschutzbeauftragte` können in der Recruitment-Fachoberfläche die Freigabehistorie lesen und aktuellen Administrationskonten für 1, 4, 8 oder höchstens 24 Stunden fachlichen Vollzugriff erteilen oder ihn vorzeitig widerrufen. Native Administration allein genügt nicht. Beginn, geplantes Ende, Freigabe und Widerruf werden app-lokal protokolliert und in Datenschutz- sowie Berechtigungsprovider einbezogen. Ein fehlender Vollzugriff wird dem betroffenen Administrationskonto sicher angezeigt; der Direktlink zur Steuerung erscheint nur bei zusätzlicher Berechtigung zur Freigabesteuerung. Technische Systemeinstellungen bleiben davon getrennt im Nextcloud-Adminbereich.

## Datenschutz

Der app-eigene Processing-Katalog beschreibt Bewerbungsakten, Interviews und
BQ, Posteingang und Dokumente, Einstellungsfreigaben, Statusmails, den
Bewerberpool sowie temporäre Adminfreigaben über den öffentlichen V1-Vertrag
des Datenschutz-Centers. Er enthält ausschließlich Policy-Metadaten und keine
personenbezogenen Laufzeitdatensätze. Noch offene Rechtsgrundlagen sowie
Retention-, Backup-, Restore-, Mailanbieter- und
Betroffenenrechtsentscheidungen bleiben als `PRIVACY-DECISION-REQUIRED`
sichtbar; beschlossene Teilregeln ersetzen keine noch fehlende technische
Lösch- oder Restore-Ausführung. Der bestehende PersonalDataProvider
liefert nur interne Nextcloud-UID-Bezüge; eine Bewerber-Selbstauskunft bleibt
bis zu einem sicheren authentifizierten Subject-Vertrag ausdrücklich offen.
Retention und Zugriffskategorien der internen Auskunft werden je Datenklasse
aus demselben Processing-Katalog abgeleitet. Festgelegte Fristen und die dort
benannten noch ausstehenden Ausführungsverträge werden gemeinsam ausgegeben;
native Administration wird nicht pauschal als fachlich berechtigt bezeichnet.

## Abnahme und Roadmap

Für die fachliche, visuelle, sicherheits- und datenschutzbezogene
Staging-Prüfung steht ein ausfüllbares
[manuelles Abnahmeformular](docs/manual-acceptance.md) bereit. Bewerbungs- und
Interview-Echtdaten werden darin nicht dokumentiert.

Geplante Erweiterungen stehen in der [Roadmap](ROADMAP.md).

## Dokumentation

- [Produktprozess](docs/product-process.md)
- [Architektur](docs/architecture.md)
- [Lokalisierungsinventar](docs/l10n-inventory.md)
- [Manuelle Abnahme](docs/manual-acceptance.md)
- [Handbuch](docs/manual/HANDBUCH.md)
- [Drittanbieterhinweise](THIRD_PARTY.md)
- [Roadmap](ROADMAP.md)
- [Changelog](CHANGELOG.md)
- [Arbeitsregeln](AGENTS.md)
