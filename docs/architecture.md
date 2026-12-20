# Architektur des ersten Filzmann-Recruitment-Durchstichs

## Technische Identität

Die Nextcloud-App-ID, Route, Asset-ID und DDEV-Mount verwenden
`flzrecruitment`. Der bestehende PHP-Namespace `OCA\FlzRecruitment` und die
app-eigenen Tabellen mit Präfix `flz_recruitment_` bleiben bewusst stabil. Dadurch kann
eine bereits angelegte lokale Installation unter der neuen App-ID dieselben
Fachdaten idempotent weiterverwenden, ohne Tabellen zu kopieren oder
umzubenennen.

## Schichten

Die App trennt Domänen- und Anwendungslogik, Datenzugriff, serverseitige
Berechtigungen, Controller und Browseroberfläche. `RecruitmentRepository`
bindet alle QueryBuilder-Werte. Controller übersetzen HTTP-Anfragen und
Fehler, entscheiden aber keine Fachregeln.

Der HTTP-Transport des Browsers liegt zentral im flz_shared-Browser-Bundle:
`js/modules/api.js` baut einen `shared.api.ApiClient`
(`window.OCA.FlzRecruitment.Shared.api`, `appId: 'flzrecruitment'`) mit der
Request-Token-Kette `_nc_auth_requestToken` → head-dataset →
`OC.requestToken` und sendet `X-Requested-With: XMLHttpRequest` bei non-GET.
`templates/index.php` und `templates/admin.php` laden `shared/api-client` vor
`modules/api`; das Bundle (`js/shared`, Lock 0.4.0 inkl. `tabs.js`) ist
committable.

Die Tab-Interaktion der dynamisch gerenderten Tablists liegt ebenfalls im
Bundle: `js/main.js` instanziiert je Tablist (Haupt-Tablist
`#flzrecruitment-tabs`, Einstellungs-Tablist `.flzrecruitment-settings-nav`)
eine `shared.ui.Tabs`-Instanz (`window.OCA.FlzRecruitment.Shared.ui.Tabs`,
`js/shared/tabs.js`) und ruft nach jedem Neu-Render der Tablist `refresh()`,
damit die neuen Tab-Elemente gebunden werden. `onChange` mappt die Tab-IDs
zurück auf `showTab(id)` bzw. `showSettingsSection(id, true)`; Klick,
ArrowLeft/ArrowRight/Home/End, aria-selected/tabindex-Roving und die
Panel-Umschaltung über `aria-controls` kommen aus dem Bundle, lokale
Tab-Handler gibt es in `js/main.js` nicht mehr. `templates/index.php` lädt
`shared/tabs` vor `main`.

Der Browserarbeitsplatz verwendet für Tabelle und Karten dieselbe bereits
serverseitig berechtigte Bootstrap-Menge. Das reine Workbench-Modul filtert
und gruppiert diese Daten, erteilt aber keine Rechte. Anlageformulare werden
über native `dialog`-Overlays geöffnet; Schließen, Escape und Fokus-Rückgabe
sind zentral gekapselt. Die manuelle Personen- und Bewerbungsanlage bleibt als
Ausnahme sichtbar, bis der geplante Postfacheingang diese Datensätze im
Regelfall erzeugt.

Der Workbench-Bootstrap ergänzt jede bereits berechtigte Bewerbung um ihre
serverseitig ermittelten Zielstati. Die Browserlogik prüft diese Liste vor
Drag-and-drop oder Tastaturaktion; der schreibende API-Endpunkt prüft
Statuskante, Version, Akteur und gegebenenfalls Bürobereich erneut und bleibt
die einzige Berechtigungs- und Fachwahrheit.

Der lokale Demo-Seed orchestriert ausschließlich vorhandene Fachservices und
verwendet stabile `demo-*`-Zuordnungsschlüssel sowie `@demo.invalid`-Adressen.
Er ist idempotent, importiert keine fremden Daten und überschreibt keine
bereits bearbeiteten Demo-Zustände.

Die Stellenmaske bezieht ihre auswählbaren Beteiligungsgruppen aus den
Rollen des öffentlichen V1-Organisationsvertrags von `flz_organization` und begrenzt sie
app-lokal je Berufsgruppe. Ein app-lokaler Adapter löst den Provider erst nach
Installations-, Aktivierungs-, Klassen- und Versionsprüfung über den
Nextcloud-Container auf. Die Personensuche verwendet ausschließlich die
native Nextcloud-Gruppensuche innerhalb der ausgewählten Gruppen. Der Server
prüft sowohl die Gruppenauswahl als auch jede übermittelte Mitgliedschaft
erneut; Browseroptionen erteilen keine Berechtigung.

Selten benötigte Pflegeoberflächen für Interviewfragen, Mailvorlagen und
Berechtigungen werden unter einem gemeinsamen Haupttab `Einstellungen`
gebündelt. Die dortige Unter-Navigation wird ausschließlich aus den bereits
serverseitig gelieferten Capabilities abgeleitet; sie ist keine zusätzliche
Berechtigungsquelle und verändert die Prüfungen der Endpunkte nicht.

## Suite-Navigation

`lib/Listener/StandaloneNavigationListener.php` ist eine dünne Subklasse des
Kategorie-A-Moduls `SuiteNavigation` aus dem app-lokalen Vendor-Bundle
`flz_shared` 0.5.0 (`OCA\FlzRecruitment\Vendor\Filzmann\Shared\SuiteNavigation`).
Ohne aktive OrgSuite registriert die App ihren eigenen Hauptnavigationseintrag
(id/app `flzrecruitment`, Order 84, Name „Recruitment“, Route
`flzrecruitment.page.index`); bei aktiver OrgSuite entscheidet der öffentliche
`SuiteMenuCapability`-Vertrag (verbindliche Fallback-Regel Simon 2026-12-01:
eigener Eintrag auch bei `menu_enabled === false` oder wenn die eigene App-ID
in `menu_apps.flz` fehlt). Gelesen wird die Capability ausschließlich über den
Vendor-`SuiteMenuReader` von der öffentlichen OCP-Capabilities-API
(`OCP\Capabilities\ICapabilitiesManager`); private Nextcloud-APIs
(`\OC\CapabilitiesManager`, `Server::get`) werden nicht verwendet. Die korrekte
NC-Schnittstelle ist `OCP\INavigationManager` (`TYPE_APPS === 'link'`).
Navigation erteilt keine Rechte.

## Zustände und Nebenläufigkeit

Bewerbungen starten in `received`. Zulässige Übergänge werden zentral
festgelegt und atomar mit einem Statusprotokolleintrag gespeichert.
Der Übergang nach `approved_for_hire` verlangt einen gültigen Bürobereich und
aktiviert in derselben versionsgeschützten Änderung den Zugriff passender
Erstbegleitungen. Dieser Zugriff kann später manuell beendet und wieder
freigegeben werden.
Für jede Assistenz-Stelle führt eine eigene, atomare Zuordnung aus
`decision_pending` in `basis_qualification`. Die BQ-Pflicht wird aus der
Stellenkategorie abgeleitet und kann nicht unabhängig gesetzt oder entfernt
werden. Das
sichtbare `BQ MM/YY` stammt aus einem stabil identifizierten Durchlauf und
nicht aus einem dynamischen Statusschlüssel. Die einfachen Ergebnisse
`suitable`, `not_suitable`, `cancelled` und `no_show` sind separat
versionsgeschützt. Eine Einstellungsfreigabe ist bei vorhandener
BQ-Zuordnung nur nach `suitable` zulässig; das Ergebnis löst sie nicht selbst
aus.
Interviewinstanzen beginnen als `not_started`, wechseln beim ersten Entwurf
nach `in_progress` und werden nach erfolgreicher Pflichtfeldprüfung
`completed`. Jede Entwurfsänderung benötigt die gelesene Versionsnummer;
abweichende Versionen werden als Konflikt abgewiesen.

Interviewinstanzen speichern den vollständigen JSON-Snapshot der verwendeten
Vorlagenrevision. Spätere Änderungen an Vorlage, Fragen oder Bubbles ändern
weder Snapshot noch Antworten bestehender Interviews.

## Berechtigungen

Recruitment konsumiert `OCA\\FlzOrganization\\PublicApi\\V1` ausschließlich über
seinen app-lokalen `OrganizationSnapshotService`. Nur Vertragsversion `1.0`
mit gültigem Snapshot liefert Rollen und Bereiche. Fehlende, deaktivierte,
alte, inkompatible, ungültige oder vorübergehend nicht verfügbare Provider
werden unterscheidbar, aber jeweils mit leeren Organisationsabbildungen
projiziert. Es gibt keinen direkten Zugriff auf interne Providerklassen,
AppConfig oder Persistenz und keinen LocalBase-Fallback.

Die sechzehn operativen App-Rechte sind eine app-eigene, versionierte
Berechtigungsmatrix und standardmäßig der Organigrammrolle `staff_hr`
zugeordnet. Organigrammrollen sind nur auswählbare Subjekte und erteilen ohne
app-eigene Zuordnung keine Aktion. Ausschließlich `Datenschutzbeauftragte`
ändern diese Rollenmatrix.
Nextcloud-Admins erhalten fachlichen Vollzugriff nur mit einer aktiven,
app-lokalen, höchstens 24 Stunden gültigen Freigabe; nativer Adminstatus allein
genügt nicht.
Mitglieder von `staff_hr` und der nativen Gruppe `Datenschutzbeauftragte` dürfen
die Freigabehistorie lesen und Freigaben für aktuelle native
Administrationskonten in der Recruitment-Fachoberfläche erteilen oder
widerrufen. Die authentifizierten Endpunkte sind deshalb nicht an die native
Adminroute gebunden; Schreibrequests bleiben CSRF-geschützt und prüfen Rolle,
Zielkonto und Dauer serverseitig. Rollenverlust, ungültige Ziele,
Persistenzfehler, Ablauf und Verlust des nativen Adminstatus verweigern ohne
zusätzliche Fachrechte. Ein fehlender Vollzugriff wird ausschließlich dem
betroffenen Administrationskonto angezeigt; der direkte Sprung zur Steuerung
erscheint nur beim selben Konto mit zusätzlicher Freigabeberechtigung.
`finance` und `payroll` erhalten allein aus ihrer Organigrammrolle keine
Recruitment-Rechte. Wird `payroll` ausdrücklich das Lese- oder
Lohnbearbeitungsrecht zugeordnet, bleibt die Projektion auf
`approved_for_hire` und `hired` begrenzt; Bewerberakte, Interviews,
Anmerkungen und BQ-Bewertungen gehören nicht dazu. Der
Erstbegleitungszugriff bleibt bis zur Einstellungsfreigabe gesperrt.

Personalreferent*innen und `Datenschutzbeauftragte` konfigurieren individuelle
Vertretungen nach fünfzehn delegierbaren operativen Fähigkeiten und globalem,
Bereichs- oder Einzelbewerbungsscope. `manage_delegations` bleibt zum Schutz
vor rekursiver Rechteausweitung selbst nicht delegierbar und kann in der
Rollenmatrix nur `staff_hr` zugeordnet werden. Globale Funktionen verlangen
weiterhin einen globalen Scope. Ungültige Rollen, Fähigkeiten, Bereiche und
Akten-IDs werden vor jeder Persistenz abgewiesen.

Die fachliche Verantwortung für Bewerbungsakten, Pool und Auswahl liegt bei
Personalreferent*innen und den von ihnen ausdrücklich benannten Vertretungen
innerhalb fester Bereiche. Eine manuelle Fünf-Sterne-Bewertung ist nur in
diesem Scope sichtbar und änderbar. Sie ist keine Berechnungsgrundlage:
automatisches Scoring, Ranking, Profiling, Sortieren, Filtern, Empfehlen oder
Entscheiden sowie automatische Folgen und externe Offenlegung sind
ausgeschlossen. Gleiches gilt für das getrennte, ausschließlich manuell
gepflegte Stammdatum `m/w/d` für Assistenz-Bewerber*innen. Es bleibt intern,
wird Assistenznehmer*innen nicht offengelegt und verbleibt bis zu einer
später gesondert modellierten Übergabe kanonisch in Filzmann Recruitment.

Die Datenschutzbeauftragten verantworten davon getrennt die Retention-Policy,
begründete Holds und die Historie temporärer Adminfreigaben. IKT verantwortet
nur den technischen Betrieb und erhält daraus keinen fachlichen Zugriff.

Die optionale Selbstauskunft `schwerbehindert oder gleichgestellt` erhält eine
eigene Schutzgrenze. GdB-Zahl und medizinische Details sind keine
strukturierten Felder und werden weder extrahiert noch bewertet. Die positive
Angabe verlangt die app-spezifische native Nextcloud-Gruppe
`schwerbehindertenvertretung`, eine fallbezogene Minimalbenachrichtigung und
einen eng begrenzten, serverseitig geprüften Zugriff auf
entscheidungsrelevante Inhalte. Die Einstellungsentscheidung bleibt bis zur
dokumentierten Beteiligung oder einer nachweisbaren, bis dahin widerrufbaren
Ablehnung der Bewerberperson gesperrt. Fehlender oder ungeklärter
Organisationsstatus wirkt deny by default. Die Laufzeitimplementierung,
Gruppenbereitstellung und Allow-/Deny-/Manipulationstests stehen aus.

Die Betriebsratsbeteiligung bleibt vollständig außerhalb dieser App. Eine
optionale Wunschanrede wird getrennt von `m/w/d`, ohne Ableitung oder
Auswahlwirkung und erst nach einer gegebenenfalls erforderlichen externen
BR-Freigabe aktiviert. In den Pool darf sie nur aufgrund der ausdrücklichen
Pool-Einwilligung gelangen.

Diese strukturelle Gruppe sowie Mail-Testmodus und
Lebenslaufextraktion werden über einen app-eigenen `ISettings`-Abschnitt im
nativen Nextcloud-Adminbereich dargestellt. Die dortigen Formulare verwenden
weiterhin die CSRF-geschützten, serverseitig erneut auf Nextcloud-Adminstatus
prüfenden API-Endpunkte. Der operative Recruitment-Einstellungsbereich bleibt
die capability-gebundene Oberfläche für PersRef-Katalogpflege und erteilt
keine administrativen Systemrechte.

Die operativen Bewerberpool-Grundwerte bleiben dagegen Teil des
Recruitment-Moduls. `manage_candidate_pool` schützt Anzeige und Änderung
serverseitig und bleibt Personalreferat sowie ausdrücklich berechtigten
Vertretungen in ihren festen Bereichen vorbehalten. Ein nativer Nextcloud-
Admin benötigt auch hierfür eine aktive app-lokale Freigabe.
Aufbewahrungsfristen und andere fachliche
Datenschutzkonfiguration gehören nicht zu dieser Fähigkeit; sie sind
ausschließlich serverseitig für Mitglieder der Nextcloud-Gruppe
`Datenschutzbeauftragte` freizugeben. BQ-Durchläufe und -Bewertungen sind ebenfalls app-lokal,
aber ausdrücklich nur als Übergangsimplementierung bis zum versionierten
Capability-/Event-Vertrag einer eigenständigen BQ-Planer-App.

Erstbegleitungen benötigen zugleich die Organigrammrolle `eb`, das getrennte
app-eigene Recht `view_first_guide_dossier` und Mitgliedschaft im Bereich der
Bewerbung. Sie lesen ausschließlich freigegebene Akten ihres Bereichs. Ein
fehlender oder nicht gültiger `flz_organization`-V1-Snapshot sperrt sämtliche daraus
abgeleiteten HR-, Lohn-, Erstbegleitungs- und Bereichsrechte. Davon
unabhängige aktive app-lokale Adminfreigaben sowie globale oder
einzelaktenbezogene Vertretungsfreigaben bleiben erhalten;
bereichsgebundene Vertretungen bleiben ohne gültige Bereichsabbildung
gesperrt. Jeder API-Pfad prüft Fähigkeit, Akteur und konkreten
Bewerbungsscope serverseitig.

## Vertragsstammdaten

Die app-eigene Tabelle `flz_recruitment_hiring_data` hält eine explizite Feldliste für
Personenstammdaten sowie die erst ab `approved_for_hire` durch LoBu
bearbeitbaren Bank-, Krankenkassen-, Steuer- und Sozialversicherungsdaten.
Unbekannte JSON-Felder,
ungültige Datums-, IBAN-, BIC- oder Zahlenwerte werden abgelehnt. Änderungen
sind optimistisch versioniert; das Berechtigungsaudit enthält nur Aktion,
Akteur, Scope und Feldnamen, niemals die sensiblen Feldwerte.

Vertragsdauer, Entgeltgruppe, ausgeschriebene und Vollzeit-Wochenstunden,
Urlaub sowie Arbeitsort liegen kanonisch an `flz_recruitment_jobs`. Der
`HiringMasterDataService` erzeugt daraus die LoBu-Projektion und leitet
KAPOVAZ für Assistenz beziehungsweise Festgehalt für andere Berufsgruppen ab.
Gehalt und Währung sind kein aktiver Vertragseingang. Familienstand wird für
neue Writes abgelehnt; ein veröffentlichter Altstand kann beim Lesen
datensparsam ausgeblendet werden, ohne die gespeicherte Historie beiläufig zu
löschen.

## Migration

Die erste Migration erstellt ausschließlich app-eigene Tabellen. Bei einer
frischen Installation legt sie diese neu an; bei der Umbenennung von
`recruitment` auf `flzrecruitment` erkennt sie die bestehenden `flz_recruitment_`-Tabellen
und übernimmt sie ohne Transformation. Die Migration ist additiv und
wiederholbar, weil jede Tabelle vor der Anlage geprüft wird.
Die zweite additive Migration ergänzt Bereich und Erstbegleitungsfreigabe an
Bewerbungen sowie getrennte Tabellen für Vertragsstammdaten und
Berechtigungsaudit. Veröffentlichte Migration 1 bleibt unverändert.
Die dritte additive Migration führte die damalige BQ-Kennzeichnung und
getrennte Tabellen für BQ-Durchläufe und Bewerbungszuordnungen ein. Bestehende
Bewerbungen werden nicht
umgeschrieben. Veröffentlichte Migrationen 1 und 2 bleiben unverändert.
Die vierte additive Migration ergänzt `desired_weekly_hours` nullable an
Bewerbungen und `profession_category` mit neutralem Bestandswert an Stellen.
Bestehende Stellen mit gesetztem historischem BQ-Merkmal werden im Mapper
weiterhin als Assistenz erkannt, weil
BQ fachlich ausschließlich dort zulässig ist. Bestehende Bewerbungen erhalten
keine erfundene Wunschstundenzahl. Veröffentlichte Migrationen 1 bis 3 bleiben
unverändert.
Die fünfte additive Migration ergänzt ausschließlich die nullable Spalte
`desired_weekly_hours_max`. Der vorhandene Wert bleibt Untergrenze oder
Einzelwert; Bestandsdaten bleiben ohne Obergrenze unverändert gültig. Die
Anwendung erzwingt `0 < von ≤ bis ≤ 80` und normalisiert gleiche Grenzen zu
einem Einzelwert. Die Migration ist durch Tabellen- und Spaltenprüfung
wiederholbar; nach Anwendung kann der Code zurückgebaut werden, die dann
ungenutzte nullable Spalte bleibt jedoch bestehen.
Die sechste additive Migration ergänzt getrennte Tabellen für Postfächer,
unveränderliche Eingangsnachrichten, Anhangsmetadaten und Zustandsaudit.
Fremdschlüssel begrenzen Zuordnung und Löschverhalten; eindeutige Indizes aus
Postfach plus externer Message-ID beziehungsweise Inhaltsfingerprint sichern
die Idempotenz auch auf Datenbankebene. Bestehende Personen, Bewerbungen und
Unterlagen werden nicht umgeschrieben. Veröffentlichte Migrationen 1 bis 5
bleiben unverändert.
Ein Rollback nach produktiver Datennutzung ist nicht automatisch möglich; die
Tabellen dürfen nur nach gesonderter Datenexport- und Löschentscheidung
entfernt werden.
Die siebte additive Migration ergänzt append-only Dokumentkommentare mit
Fremdschlüssel zum Anhang, optionalem Seiten- und Spaltenanker sowie einem je
Anhang eindeutigen Client-Schlüssel. Bestehende Originale und Zuordnungen
werden nicht verändert. Nach produktiver Kommentarnutzung darf auch diese
Tabelle nur nach einer gesonderten Export- und Löschentscheidung entfernt
werden.
Die achte additive Migration ergänzt die zuvor nicht vorhandenen
Bewerbungsfelder `previous_experience`, `german_language_level` und
`free_comment` mit leeren Standardwerten. Bestehende Bewerbungen werden nicht
inhaltlich transformiert. Eine neue Tabelle hält PDF-Fundstelle,
Zielbewerbung, Zielfeld, ausgewählten Text, angewandten und resultierenden
Wert, normierte Rechtecke, Akteur und Client-Schlüssel. Fremdschlüssel sichern
Anhang und Bewerbung; der eindeutige Client-Schlüssel pro Anhang verhindert
doppelte Requestausführung. Bereits in `flz_recruitment_hiring_data` vorhandene
Geburtsdaten bleiben unverändert und werden nicht dupliziert. Die Migration
ist additiv und wiederaufnehmbar; nach Datennutzung bleiben Spalten und
Nachweistabelle auch bei einem Code-Rollback bestehen.

## Posteingang und Dokumente

Der erste Eingangs-Durchstich verwendet Nextcloud `IAppData` als private,
nicht teilbare Importablage für validierte PDF-Originale. Der Pfad
`mail-inbox/message-{id}/{sha256}.pdf` wird ausschließlich serverseitig aus
persistierter Nachrichten-ID und Inhaltsfingerprint erzeugt; Originalnamen
werden nur als Metadatum gespeichert und nie zu einem Dateipfad. Vor der
ersten Mutation werden MIME-Typ, PDF-Signatur, Anzahl, Einzel- und Gesamtgröße
validiert. Ein identischer Import wird über externe Message-ID oder
Inhaltsfingerprint erkannt und schreibt weder Datenbank noch Datei erneut.

Aus einem Eingang im Zustand `neu` oder `unklar` können berechtigte
Bearbeitungskräfte eine Person und eine Bewerbung für eine ausgewählte,
aktive Stelle erzeugen. Dieser Pfad verlangt serverseitig sowohl die
globale Posteingangsberechtigung als auch `edit_applications`. Person,
Bewerbung, einzeln bestätigte leere Zielfelder, Nachrichtenzuordnung und Audit
werden in einer Datenbanktransaktion geschrieben. Stellen-ID, Zustand und
optimistische Nachrichtenversion werden unmittelbar vor der Mutation erneut
geprüft; jeder Fehler rollt sämtliche Einfügungen zurück.

AppData ist hier die unveränderliche interne Eingangsquelle, nicht die
nutzergesteuerte, teilbare Hauptakte. Der geschützte Dokumentendpunkt nimmt
keinen Dateipfad entgegen, sondern löst eine numerische Anhangs-ID über die
Datenbank auf. Bei unzugeordneten Nachrichten verlangt er die globale
Posteingangsberechtigung, nach Zuordnung das Leserecht auf genau diese
Bewerbungsakte. Erst danach wird der ausschließlich serverseitig erzeugte
Pfad gelesen, der MIME-Typ erneut begrenzt und der Inhalt gegen den
persistierten SHA-256-Wert geprüft. Die Antwort ist `application/pdf`, inline,
privat, nicht cachebar, mit `nosniff` und einer Sandbox-CSP.

Die Oberfläche rendert PDFs über die app-lokal gebündelte und gepinnte
PDF.js-Version 6.2.108 in einer modalen Lightbox. Die zentrale Quelle ist das
Kategorie-A-Paket `flz_shared/packages/pdfjs` (ADR 0001); die app-lokale Kopie
`js/vendor/pdfjs` wird reproduzierbar daraus gebaut
(`php scripts/build-app-bundle.php --component=pdfjs` in `flz_shared`) und ist
im CycloneDX-Inventar gepinnt. Der Parent-Scanner erzwingt pro PURL
identische Baumhashes über alle Apps hinweg. Es gibt keine Laufzeitabfrage
an ein CDN und keine Abhängigkeit von internen Assets der Nextcloud-
PDF-Viewer-App. Das dynamische `import` von `pdf.min.mjs` samt globaler
`GlobalWorkerOptions`-Konfiguration (Worker-, Font- und CMap-URLs) liegt im
zentralen Kategorie-A-Browser-Modul `pdfjs-loader` aus `flz_shared`
(`packages/browser/src/pdfjs-loader.js`, Browser-Bundle 0.4.0), gebündelt als
`js/shared/pdfjs-loader.js` und exponiert als
`window.OCA.FlzRecruitment.Shared.pdfjs`
(`assetUrl()`/`load()`); `templates/index.php` lädt es vor
`modules/pdf-lightbox`. Die Lightbox- und Markierungslogik bleibt app-lokal.
Canvas und Textschicht erlauben Textauswahl; eine eigene
Overlay-Schicht erfasst grafische Bereiche. Eine manuelle Seiten- und
Quelltexteingabe bleibt als tastaturbedienbarer Alternativweg verfügbar.

Eine Feldverknüpfung friert Anhang, Bewerbung, Seite, normierte Rechtecke,
Quelltext, Zielfeld und angewandten Wert ein. Zulässige Ziele sind
Vorerfahrung, Deutschniveau, Geburtsdatum, Geburtsort und freier
Bewerbungskommentar. Anwendung und Herkunftsnachweis werden in einer
Datenbanktransaktion geschrieben. Strukturierte vorhandene Werte verlangen
eine ausdrückliche Ersatzbestätigung; der freie Kommentar wird serverseitig
mit Zeilenumbruch an den unveränderten Bestand angehängt. Optimistische
Versionen verhindern den Ersatz zwischenzeitlich geänderter Werte, und ein
Client-Schlüssel macht Wiederholungen idempotent.

Lesen folgt dem Dokumentenscope. Schreiben verlangt zusätzlich
`manage_documents` sowie für Bewerbungsfelder `edit_applications` oder für
Geburtsdaten `edit_hiring_data`. Unzugeordnete Dokumente können betrachtet,
aber nicht mit einem Datensatz verknüpft werden. Die frühere Tabelle für freie
und spaltenbezogene Dokumentnotizen bleibt aus Rückwärtskompatibilität
erhalten; die aktuelle Oberfläche erzeugt daraus keine neuen Einträge.
Weitere
Aktenunterlagen, Shares, Virenprüfung, Export, Backup-/Restore-Abnahme und
Aufbewahrung bleiben Folgeentscheidungen.

## Statusmail-Entwürfe und Versand

Eine aktivierte Regel je zulässiger Statuskante verweist auf genau eine
versionierte Mailvorlage; dieselbe Vorlage darf von beliebig vielen Regeln
referenziert werden. Alle Rückzugskanten werden beim Upgrade auf eine
gemeinsame Vorlage konsolidiert. Der Statusservice löst die aktuelle Revision und die
kanonische Personenadresse vor der Mutation auf und speichert Statuswechsel,
Audit und den vollständig gerenderten Entwurf in einer Transaktion. Der
Client-Schlüssel verhindert doppelte Entwürfe bei Requestwiederholung; spätere
Vorlagenänderungen verändern vorhandene Snapshots nicht.

Reguläre Statuskanten können den optionalen Kurzfragebogen überspringen. Ein
darüber hinausgehender Prozesssprung verlangt neben `edit_applications` die
getrennte Fähigkeit `override_status_transitions`. Sie ist standardmäßig
`staff_hr` zugeordnet und kann wie die übrigen operativen Rechte ausdrücklich
delegiert werden. Der Server prüft diese
Grenze unabhängig von der bestätigenden Dropdown-Oberfläche und schreibt das
Auditereignis `status_transition_overridden` in derselben Transaktion. Die
fachlichen Schutzgrenzen für BQ, Einstellungsfreigabe, gültigen Bürobereich,
bekannte Stati und optimistische Versionen sind nicht übersteuerbar.

Die Versandfreigabe ist eine zweite, CSRF-geschützte und an `communicate` plus
Bewerbungsscope gebundene Aktion. Sie friert Betreff, Text, bewusst
freigegebene Zieladresse, Testmodus und Zeitpunkt ein. Eine zentrale
AppConfig-Einstellung kann ausschließlich durch Nextcloud-Admins geändert
werden und ersetzt serverseitig den Zustellempfänger durch eine validierte
Testadresse. Ursprüngliche, freigegebene und tatsächliche Adresse bleiben
getrennt; Mailinhalte werden nicht in technische Logs geschrieben.

Ein registrierter `TimedJob` beansprucht fällige Outbox-Einträge atomar,
versendet über das öffentliche Nextcloud-`IMailer`-Interface und markiert erst
danach Entwurf und Auftrag als versendet. Fehler führen zu begrenztem
exponentiellem Retry; nach 15 Minuten werden verwaiste Worker-Claims wieder
freigegeben. Die eindeutigen Entwurfs- und Auftragskennungen verhindern interne
Doppelaufträge. Weil Mailtransport und Datenbank keine gemeinsame Transaktion
besitzen, bleibt bei einem Prozessabbruch genau zwischen externem SMTP-Erfolg
und lokaler Quittierung das allgemeine At-least-once-Risiko eines erneuten
Transportversuchs bestehen.

Alle `now`-Anker der Statusmail-Services (`StatusMailService::approveDraft`,
`StatusMailDeliveryService::deliverOne`) liegen in UTC wie überall im Codebase.
Die Speicherung und der Fälligkeitsvergleich erfolgen über
`PARAM_DATETIME_IMMUTABLE` instant-basiert gegen die UTC-gespeicherten Werte;
die Anzeige liest `scheduled_at` als UTC. Nur die Wanduhr von „Kommender
Montag“ (09:00) ist als UTC-Zeit zu lesen.

Die additive Migration 11 ergänzt an Vorlagenrevisionen und Entwürfen einen
Formatsnapshot. Vorhandene Datensätze bleiben ausdrücklich `plain`; nur neu
gespeicherte Rich-Text-Inhalte tragen `html`. Außerdem ergänzt sie für jede
noch unbelegte Kante der kanonischen Statusmatrix genau eine neutrale,
deaktivierte Standardregel samt eigener Vorlage. Bereits vorhandene Regeln
werden weder umgehängt noch überschrieben; ein abgebrochener Lauf ist pro
Statuskante fortsetzbar.

Migration 13 konsolidiert ausschließlich die Rückzugskanten auf die älteste
dort bereits verwendete Vorlage. Migration 14 ergänzt die Stellen additiv um
Tarif- und Vertragsfakten; bestehende Einstellungsdaten werden dabei weder
kopiert noch umgeschrieben.

HTML wird vor Revision, Entwurfsspeicherung, Freigabe und Transport auf
`p`, `br`, `strong`, `em`, `ul`, `ol`, `li` und `a` begrenzt. Links erlauben
nur `https`, `http` und `mailto`; aktive Inhalte, Styles und Eventattribute
werden entfernt. Der Transport erhält den bereinigten HTML-Body und eine
daraus erzeugte Klartextalternative. Legacy-Klartext wird vor einer
Rich-Text-Bearbeitung escaped und niemals als historisches HTML interpretiert.
Auch aufgelöste Werte aus Personen- und Stellendaten werden kontextgerecht als
Text escaped, damit sie keine erlaubten HTML-Elemente oder Linkziele
einschleusen können.

## Processing-Metadaten

Der zusätzliche `ProcessingMetadataProvider` veröffentlicht den app-eigenen
Katalog `resources/privacy-processing.json` lazy über den öffentlichen
Standalone-V1-Vertrag des Datenschutz-Centers. Er trennt Bewerbungsakte,
Interviews und BQ, Posteingang und Dokumente, Einstellungsfreigabe,
Statusmail-Kommunikation, Bewerberpool, SBV-Beteiligung, manuelle
Betroffenenrechte und temporäre Adminfreigaben. Der
Katalog enthält keine personenbezogenen Laufzeitdaten und ersetzt fehlende
fachliche Entscheidungen nicht durch technische Defaults.

Die subjectgebundene Projektion interner Nextcloud-UID-Bezüge bleibt vom
externen Bewerber-Subject getrennt. Der beschlossene manuelle Prozess beginnt
mit einer Identitätsprüfung außerhalb der App. Personalreferat übergibt danach
nur eine stabile Bewerber-ID an das Datenschutz-Center; eine Suche oder
Zuordnung anhand von Name oder E-Mail-Adresse bleibt verboten.
Datenschutzbeauftragte prüfen die app-eigene Vorschau und versenden sie erst
manuell über einen verifizierten externen Kanal. Der Provider-, Vorschau- und
Rechtevorgangsvertrag ist noch nicht implementiert.

Für reguläre Bewerbungsakten und zugehörige Unterlagen gilt ab fachlichem
Verfahrensabschluss einschließlich der Kommunikation ein administrativ
konfigurierbarer Standardwert von sechs Monaten. Zur Einstellung freigegebene
Akten dürfen ab Freigabe höchstens sechs Monate für selektiven manuellen
Export oder erforderliche Weiterbearbeitung vorgehalten und früher manuell
gelöscht werden. Die freiwillige, versioniert nachweisbare Pool-Einwilligung bildet
eine getrennte Verarbeitung für aktuell nicht angenommene oder initiativ
Bewerbende und verwendet zwölf Monate ab Erteilung oder Erneuerung als
administrativ konfigurierbaren Standardwert. Beide Werte dürfen durch
Mitglieder der Gruppe `Datenschutzbeauftragte` verkürzt oder verlängert werden;
der jeweils aktuelle Wert wird anhand des ursprünglichen Triggers auch auf
bereits vorhandene Daten angewendet. Eine rückwirkende Verlängerung des Pools
ersetzt keine passende Einwilligung und hebt einen Widerruf nicht auf. Die
Poolverarbeitung bewahrt relevante Bewerbungsunterlagen, nicht aber
Interviewantworten, Freitextnotizen oder BQ-Daten. BQ-Teilnahme,
-Zuordnung und -Ergebnis beeinflussen weder Poolaufnahme noch Poolfrist.
Widerruf beendet die aktive Poolnutzung und löscht Profil, Unterlagen und
personenbezogenen Einwilligungsnachweis unmittelbar. Nach Ablauf gilt eine
zehntägige, ausschließlich der Erneuerung dienende Sperrphase ohne Matching,
Kontakt oder Hinweise; danach wird ohne Erneuerung vollständig gelöscht.
Vierzehn Tage vor Ablauf ist genau eine inhaltsarme Erinnerung zulässig.
Als vorläufige Arbeitsgrundlage ist für das reguläre Bewerbungsverfahren
§ 26 Abs. 1 BDSG und für den getrennten Pool Art. 6 Abs. 1 lit. a DSGVO
dokumentiert. Das ersetzt weder die abschließende rechtliche Prüfung je
Datenklasse noch eine rechtliche Zertifizierung.

Poolkontakte zu neu passenden Ausschreibungen beruhen höchstens auf
transparenten Regelvorschlägen zu Berufsgruppe, Stundenkorridor und Region.
Sie benötigen in jedem Fall Prüfung, Bestätigung und manuellen Versand durch
Personalreferat oder fest bereichsgebundene Vertretungen. Poolaufnahme,
Kontakt und Bewerbungsentscheidung werden nicht automatisch ausgelöst. Eine
neue Bewerbung ist ein eigenständiger Datensatz; Poolfelder und Unterlagen
dürfen nur nach ausdrücklicher Bestätigung als bearbeitbare Vorlage übernommen
werden. Der minimale Kontaktlog wird mit der Poolakte gelöscht.
`retention_state` begründet weiterhin keine ausführende Retention-Policy.
Der interne PersonalDataProvider ordnet seine Bearbeitungs-, Dokument-,
Kommunikations-, Pool- und Adminfreigabebeiträge den jeweiligen
`processing_id`-Einträgen des Processing-Katalogs zu. Seine Retentionsangabe
übernimmt Trigger, Frist, Maßnahme und Bedingungen dieses Eintrags;
Zugriffskategorien stammen aus dessen `access_roles`. Eine unbekannte
Datenklasse oder ein fehlender Verarbeitungseintrag bricht die Auskunft mit
einem erkennbaren Fehler ab, statt eine allgemeine Policy zu erfinden.
Technische Löschreihenfolge, Policyversion und Wirksamkeitszeitpunkt,
rückwirkende Neuberechnung, rechtliche und datenschutzrechtliche Sperren,
Atomarität, Nebenläufigkeit, Idempotenz, Wiederholungsverhalten,
datensparsame Fehlernachweise, Fehlerrückbau, Provider-/Consumer-Verhalten
und Restore-Neuplanung aus dem ursprünglichen Trigger sowie
Mailanbieter-, Drittland- und Backup-Entscheidungen bleiben sichtbar offen.
Policyänderungen dürfen nur `Datenschutzbeauftragte` vornehmen; ihre Version
und ihr Wirksamkeitszeitpunkt werden 24 Monate auditierbar gehalten und
mindestens jährlich durch diese Gruppe überprüft. Nach einem Restore werden
abgelaufene ungesperrte Daten aus dem ursprünglichen Trigger erneut zur
Löschung eingeplant. Eine spätere Ausführung läuft automatisch ohne manuelle
Einzelfreigabe.
Nach automatischen Wiederholungsversuchen erhält `Datenschutzbeauftragte` nur
App, Datenklasse, Zeitpunkt und technische Referenz. Der technische
Fehlernachweis enthält keine Bewerbungsinhalte und wird nach dreißig Tagen
gelöscht.
Automatische Löschung wird erst nach Umsetzung und Abnahme dieses Vertrags
behauptet.

Rechtevorgänge speichern ausschließlich stabile Bewerber-ID, Zeitpunkte und
Ergebnis und werden sechs Monate nach Abschluss gelöscht. Korrekturen führt
das zuständige Personalreferat beziehungsweise seine fest bereichsgebundene
Vertretung aus; Datenschutzbeauftragte bestätigen sie im Vorgang. Bei
Löschwünschen schützen aktive rechtliche oder datenschutzrechtliche Sperren
den konkret benannten Rechtszweck, sperren aber Auswahl, Pool, Kommunikation
und Export. Nur `Datenschutzbeauftragte` dürfen eine Sperre begründet und
auditiert aufheben. Manuelle Exporte protokollieren Empfänger, Umfang und
Zeitpunkt für sechs Monate, jedoch keine Kopie der Daten.

## Spätere Integrationen

Der IMAP-Empfangsadapter (`ImapInboundMailboxAdapter` über `ImapConnection`)
verwendet ausschließlich öffentliche Protokollschnittstellen (RFC 3501 über
Streams, ohne PHP-Erweiterung) und liest keine Tabellen anderer Apps. Er deckt
Kopano und IMAP-Standard über dieselbe Protokollschnittstelle ab; Kopano
erzwingt TLS und kann eine adminseitige Servervorgabe nutzen. Der Adapter
übergibt normalisierte Nachrichten an den vorhandenen `MailInboxService`;
Message-ID, Inhaltsfingerprint und persistente Fehlerzustände sind Teil dieser
Grenze. Die Postfachkonfiguration liegt app-weit im nativen `IAppConfig`, das
Passwort ausschließlich `ICrypto`-verschlüsselt mit sensitivem Flag; Listen,
Antworten und Logs enthalten niemals Secrets. Der `InboundMailboxFetchJob`
ruft alle aktivierten Postfächer alle 15 Minuten ab (UID-Watermark und
UIDVALIDITY je Postfach, vollständiger Rescan bei serverseitigem Reset,
Duplikate werden fachlich gefiltert), und die Admin-Routen des
`InboundMailboxAdminController` bleiben auf native Nextcloud-Admins beschränkt
und CSRF-geschützt. Der Statuswechsel-Versand nutzt die oben beschriebene
Outbox; Antwortzuordnung und weitere Nachrichtentypen bleiben getrennte
Folgepakete.

Die `ApplicationMailFieldExtractor`-Komponente arbeitet rein auf bereits
empfangenem Mailtext und normalisiertem Text textbasierter Lebensläufe und
schreibt weder Daten noch Dateien. Der validierende `MailInboxService` liest
PDF-Text zuvor lokal und ohne Netzwerkzugriff bevorzugt über Poppler
`pdftotext`, ersatzweise über Ghostscript `txtwrite`; Eingabe, Ausgabe,
Größenlimit, 15-Sekunden-Grenze und temporäre Dateien bleiben innerhalb der
Importgrenze. Ein- und Ausgabe werden vor dem Prozessstart mit Modus 0600
in einem zufälligen privaten 0700-Arbeitsverzeichnis angelegt. Die Ablage ist
damit auch bei einer allgemeinen Umask 0022 nicht für andere lokale Konten
lesbar; Erfolg und Fehlerpfade entfernen Dateien und Arbeitsverzeichnis.
Ein Fehlschlag blockiert den unveränderten Mailimport nicht,
liefert aber keine PDF-basierten Vorschläge. Der Feldextraktor
liefert ausschließlich quellmarkierte Vorschläge aus bekannten Feldlabels,
einer eindeutigen unbeschrifteten Body-Adresse oder als Rückfall aus der
normalisierten Absenderadresse. Namen verwenden eine konservative Kette aus
Selbstvorstellung, Grußsignatur, Absender-Anzeigename und eindeutig
segmentierter persönlicher Adresse; Rollen- und Zahlenmuster sind gesperrt.
Die Formular-Berufsrichtung ist eine
technische Kategorie, keine Stelle und keine Berechtigung. PDF-Anhänge und die
Originalnachricht werden nicht vom Feldextraktor, sondern von der
übergeordneten, validierenden Inbox-Grenze verarbeitet. Die admin-geschützte
AppConfig-Auswahl kennt aktuell ausschließlich die regelbasierte Verarbeitung.

Die Engine ist eine optionale Deployment-Fähigkeit und keine implizite
Funktionszusage. Der PHP-Prozess ermittelt `pdftotext` beziehungsweise `gs`
aus seinem tatsächlichen `PATH`; feste Host- oder Containerpfade sind nicht
Teil des Vertrags. App und Produktinstaller verändern keine Systempakete.
Nicht ausführbare oder unbekannte Programme, deaktiviertes `proc_open`, ein
Enginefehler, Timeout oder eine Ausgabe oberhalb des Limits liefern
kontrolliert keinen Text. Temporäre Ein- und Ausgaben werden auf jedem Pfad
entfernt. Runtime-Erkennung und Adminanzeige bleiben die kanonische Aussage
über die konkrete Installation.

Ein lokales Server-Modell ist als nicht aktivierbare Zukunftsoption sichtbar;
seine spätere Aktivierung setzt einen installierten, ausschließlich lokalen
Provider sowie eigene Datenschutz-, Qualitäts-, Ressourcen- und
Fehlergrenzentests voraus. Die bestätigte Mailzuordnung übernimmt nur die
dabei einzeln ausgewählten und gegebenenfalls korrigierten Werte aus einem
eng erlaubten Satz normalisierter Vorschläge transaktional in leere
Vertrags- beziehungsweise Bewerbungsfelder. Vorerfahrung und Deutschniveau
verwenden dabei dieselbe kanonische Wertnormalisierung wie die kontrollierte
PDF-Feldverknüpfung; Wunschstunden verwenden dieselbe Bereichsregel wie die
Bewerbungsanlage. Nicht ausgewählte, unbekannte, nicht tatsächlich erkannte
oder ungültig korrigierte Werte werden nicht übernommen; manipulierte
Requests scheitern vor jeder Mutation. Die Nachrichtenzuordnung und
Vorbelegung schlagen gemeinsam fehl; protokolliert werden nur die betroffenen
Feldnamen, keine Werte.
