# Changelog

## Unreleased

- Berechtigungsmatrix right-change (2026-12-31): Neuer `RecruitmentPermissionChangeHandler` (V1, `DetailedPermissionChangeHandler`) reicht Detail-Zeilen der Matrix schreibend durch — `RecruitmentPermissionSettingsService::setGroupAssigned()` bildet die gewählte Gruppe über den Organigramm-Snapshot auf die Rolle ab und persistiert ausschließlich die native `roleCapabilities`-Liste in `permission_settings` (Revision inkrementiert, fachliche Rollen-Schranken greifen serverseitig). Registrierung als Listener auf `RegisterPermissionChangeHandlersEvent` (nur wenn flz_permission_matrix aktiv). 4 neue l10n-Schlüssel. Test: `tests/PermissionChangeHandlerTest.php` — PHP- und JS-Suite grün.

- - Graduelle Berechtigungen (2026-12-29, Simon): Admin-Vollzugriff aufgeteilt — `recruitment.manage_temporary_admin_access` (Freigaben erteilen/widerrufen) und `.read` (Historie lesen); abgeleitete Schlüssel erben das Label der Basis-Capability. 2 neue l10n-Schlüssel. Tests: PermissionProviderTest, PHP-Suite grün.

- Rollenschlüssel-Nutzung an flz_organization gemeldet: Neuer optionaler Provider-Listener `lib/Listener/OrganizationRoleUsageQueryListener.php` beantwortet das öffentliche `OrganizationRoleUsageQueryEvent` (V1) mit allen von der App-Logik verwendeten Rollenschlüsseln — persistierte Berechtigungsmatrix (`RecruitmentPermissionSettingsService::allUsedRoleKeys()`) plus Berufsgruppen-Schlüssel (`JobResponsibilityService::allProfessionRoleKeys()`). Unbedingte Registrierung in `Application::register` (kein `class_exists`-Guard — Boot-Reihenfolge; Standalone: Event wird nie dispatcht, instanceof-Prüfung im Listener). Damit sperrt flz_organization die Bearbeitung verwendeter Rollenschlüssel. Test: `tests/OrganizationRoleUsageQueryListenerTest.php` (gegen Stub-Vertrag in `tests/stubs/FlzOrganization`, da ProviderMissingGuardsTest den echten Provider in Tests ausschließt); PHP-Suite grün.

- DC-01 Demo-Content (2026-12-19, TDD): Neues Demo-Pack `flzrecruitment-demo` (`RecruitmentDemoPackService` implementiert `DemoContentPackInterface` aus dem neu gerollten flz_shared-Vendor-Bundle 0.9.3). `install()` provisioniert das Demokonto `flz-demo-recruiting-hr` (Gruppe `flz-demo-recruiting`) über `DemoAccountProvisioningService` in der gemeinsamen Suite-Registry und spielt den bestehenden synthetischen Demodatensatz ein; `cleanup()` entfernt ausschließlich app-eigene Demo-Daten (Marker: `@demo.invalid`, `demo-`-Stellen-Schlüssel, `(Demo)`-Vorlagen, fester BQ-Demodurchlauf) plus die registrierten Demokonten — idempotent, Fremddaten unberührt. Demo-Daten erreichen nie den Status `hired` (ZM-07: read-only-Vertrag an `bq_hiring_event_inbox` bleibt unberührt). Admin-Auslöser: `DemoAdminController` (serverseitiger Admin-Check, CSRF, `confirmed===true` sonst 400/403) mit Routen `POST /api/admin/demo-pack/install|cleanup`, occ `flzrecruitment:demo:seed`/`flzrecruitment:demo:cleanup`, `DemoContentStateChangedListener` (setActive 1:1 auf AppConfig `demo_content_active`), Demo-Sektion in der Admin-Oberfläche (Status + aria-live + bestätigungspflichtige Buttons). Neue Löschmethoden in `RecruitmentRepository`/`RecruitmentUseCaseService` (transaktional, gebundene Parameter). Tests: `DemoPackContractTest`, `RecruitmentDemoPackServiceTest` (inkl. Fremddaten-sicher + Preflight-Abweisung), `DemoAdminControllerTest` (403/400/200/500), `DemoContentStateChangedListenerTest`, `DemoDataServiceTest` (Cleanup + ZM-07), `DemoCommandContractTest`, `admin-demo.test.mjs` — `php tests/run.php` und `node tests/run-js.mjs` grün.

- RECR-POOL-ACTIVATION (Teilumsetzung 2026-12-08, TDD): Widerruf löscht Pooleintrag, Matches und personenbezogenen Einwilligungsnachweis vollständig (`CandidatePoolStore::deleteCandidatePoolEntry`, transaktional in `RecruitmentRepository`); nach Ablauf gilt eine 10-tägige Erneuerungs-Sperrfrist ohne Matching/Kontakt (`CandidatePoolService::LOCK_DAYS`, `deleteLockedExpiredEntries` im Maintenance-Job), Erneuerung während der Sperrfrist reaktiviert; Friständerung rechnet `expiresAt` aktiver Einträge ab dem ursprünglichen Einwilligungszeitpunkt neu (`recalculateActiveExpiries`, wird beim Settings-Save ausgeführt); Reminder-Default 14 Tage; Settings-Pflege nur noch durch Gruppe „Datenschutzbeauftragte“ (`requirePrivacyOfficer`). Tests: `CandidatePoolServiceTest` (7 Fälle inkl. Deny/Nicht-in-Sperrfrist/Doppel-Widerruf), `CandidatePoolSettingsServiceTest`, `ApiControllerExecutionTest` (DPO-Gate 403/200) — volle PHP-Suite grün.

- Store-Release 0.11.0-rc.20 live (2026-12-08): Zertifikats-PR #1552 gemerged, App registriert (HTTP 201), signierter Kandidat `nc35-rc20261208-01` (SHA-256 `b8bb496f…ae14`) als v0.11.0-rc.20 auf GitHub + Store-POST HTTP 201; Store-Seite listet 0.11.0-rc.20. Ab jetzt Production (ADR 0005). MKT-REC-01 erledigt.

- Store-Readiness 2026-12-08: Zertifikats-PR #1552 gemerged (13:29:56Z), crt verifiziert; Kandidat `nc35-rc20261208-01` aus HEAD `83034f6` in DDEV signiert und sha512-verifiziert inkl. Negativtest — signiertes Archiv `dist/flzrecruitment-store-nc35-rc20261208-01-signed.tar.gz` (SHA-256 `b8bb496f…ae14`, 424 Dateien). Verbleibend: App-Registrierung + Store-Release (Simon). Details in `docs/store-readiness.md`.
- Store-Readiness: Kandidat `nc35-rc20261207-01` aus HEAD `64fe543` gebaut (Gate exit 0, SHA-256 `7b88d6bc…02fb8`, signierfertig). Zertifikats-PR #1552: angeforderte Änderungen adressiert (AI-Offenlegung im PR-Template, DCO grün) — wartet auf Merge; danach crt holen + DDEV-Signierung + Store-Release (Delivery-Ereignis Simon). Details in `docs/store-readiness.md`.
- info.xml: Marketing-Positionierung (DSGVO/Self-Hosted/AGPL, Filzmann-Brand) in name/summary/description; website/bugs-URL ergaenzt; l10n-Kataloge synchronisiert.
- `RecruitmentPermissionProvider` projiziert den Erstbegleitungszugriff nicht mehr pro
  Bereich, sondern als eine Regel mit Scope `released-first-guide-access:own-area` und
  reiner EB-Bedingung („im eigenen Bereich“ bleibt in der Detailspalte). Die
  Berechtigungsmatrix zeigt dadurch 37 statt 39 Zeilen; das fachliche
  Berechtigungsverhalten ist unverändert (TDD: Provider-Test red→green, Suiten grün).
- Tab-Interaktion (B-tabs, letzter Tab-Consumer): Die dynamisch gerenderten
  Tablists in `js/main.js` (Haupt-Tablist `renderTabs()`, Einstellungs-Tablist
  in `renderSettings()`) werden von `shared.ui.Tabs` aus dem Browser-Bundle
  0.4.0 getrieben (`window.OCA.FlzRecruitment.Shared.ui.Tabs`); das Bundle wird
  nicht neu gebaut. `templates/index.php` lädt `shared/tabs` vor `main`.
  Nach jedem Neu-Render einer Tablist wird `refresh()` gerufen, damit die neuen
  Tab-Elemente gebunden werden; die lokalen Klick-/Keydown-Handler der Tabs
  entfielen. `onChange` mappt die Tab-IDs zurück auf `showTab(id)` bzw.
  `showSettingsSection(id, true)`. Sichtbares Verhalten identisch
  (activeTab-Initialwahl, aria-selected, tabindex-Roving, Panel-Umschaltung,
  showTab bei Klick/Tastatur, Fokus bei Tastatur); Home/End in der
  Haupt-Tablist waren bisher nicht belegt und sind neu ein reines
  Accessibility-Upgrade ohne sichtbare Änderung. Tests:
  `tests/tabs-ui.test.mjs` (neu: Bindung, Initialwahl, Klick, Pfeiltasten,
  Home/End, Wrap, Fokus, refresh nach Re-Render), `tests/shared-bundle-runtime.test.mjs`
  (Tabs-Verhalten inkl. refresh(), Bundle-Vertrag bleibt 0.4.0),
  `UiContractTest` (Include-Reihenfolge `shared/tabs` vor `main`,
  `shared.ui.Tabs` + `refresh()` statt lokaler Arrow-Handler).
- Browser-Bundle `js/shared` auf flz_shared `@filzmann/shared-browser` 0.4.0
  neu gebaut (Lock 0.4.0, jetzt inkl. `tabs.js` mit `shared.ui.Tabs`);
  Vertragstests auf Version/Dateiliste angepasst
  (`PdfJsAssetContractTest`, `tests/shared-bundle-runtime.test.mjs`).
- API-Transport (B-api): `js/modules/api.js` nutzt statt eigenem fetch-Transport
  den gebündelten `shared.api.ApiClient`
  (`window.OCA.FlzRecruitment.Shared.api.ApiClient`, `appId: 'flzrecruitment'`,
  `requestToken` aus der bisherigen `_nc_auth_requestToken`/head-dataset/
  `OC.requestToken`-Kette, `errorMessage` mit bisherigem
  `message||translate`-Fallback, `error.status` am Fehler). `X-Requested-With:
  XMLHttpRequest` wird bei non-GET über `options.headers` ergänzt;
  Endpoint-Methoden `root.RecruitmentApi.*` inkl. `clientKey`/`jobKey` in den
  Bodies sind unverändert. `templates/index.php` und `templates/admin.php`
  laden `shared/api-client` vor `modules/api`. Header-Änderung: `requesttoken`
  und `Content-Type: application/json` werden nun auch bei GET gesendet;
  `Accept`/`credentials` entfallen (fetch-Default `same-origin`). Fehlender
  Token wird nicht mehr lokal abgelehnt, sondern serverseitig per CSRF (412)
  abgewiesen. `tests/api-csrf.test.mjs` auf den echten Bundle-ApiClient
  umgestellt, `AppIdentityContractTest` prüft Include-Reihenfolge.
- Zeitzonen-Konvention (B-tz): `StatusMailService::approveDraft()` und
  `StatusMailDeliveryService::deliverOne()` verankern `now` jetzt in UTC statt
  Europe/Berlin (Codebase-Konvention). Konsum geprüft: Alle DB-Vergleiche und
  -Speicher laufen über `PARAM_DATETIME_IMMUTABLE` (instant-basiert, von der
  Anker-Zeitzone unabhängig), die Anzeige liest `scheduled_at` als UTC; nur die
  Wanduhr von „Kommender Montag“ (09:00) verschiebt sich von Europe/Berlin auf
  UTC. `StatusMailWorkflowTest` und `tests/integration/StatusMailSmoke.php`
  auf UTC-Anker umgestellt; `docs/manual-acceptance.md` (K4) angepasst.
- CSS (B-css): Tote Fremdprefix-Kopien der Admin-Grant-Warnung
  (`.flz-room-admin-grant-warning`, `.bq-admin-grant-warning`,
  `.data-protection-admin-grant-warning` inkl. `summary`-/`__details`-Varianten)
  aus `css/style.css` entfernt; das Styling kommt aus den injizierten
  `.flz-shared-warn-trigger`-Styles in `shared/overlay.js`, das Template nutzt
  bereits `class="flz-shared-warn-trigger"`. Sichtbares Verhalten unverändert.

- Zentraler pdfjs-Loader (Kategorie A): Der app-lokale pdfjs-Loader in
  `js/modules/pdf-lightbox.js` (dynamisches `import` von
  `js/vendor/pdfjs/pdf.min.mjs` + `GlobalWorkerOptions`) ist durch das Modul
  `pdfjs-loader` aus dem flz_shared-Browser-Bundle ersetzt
  (`window.OCA.FlzRecruitment.Shared.pdfjs` mit `assetUrl()`/`load()`).
  Browser-Bundle `js/shared` neu gebaut (Lock `@filzmann/shared-browser`
  0.3.0, jetzt inkl. `pdfjs-loader.js`); `templates/index.php` lädt
  `shared/pdfjs-loader` vor `modules/pdf-lightbox`. `getDocument` erhält nur
  noch `url`/`wasmUrl`/`withCredentials`, da Worker-, Font- und CMap-URLs
  global vom Loader gesetzt werden; das js/vendor/pdfjs-Asset bleibt gepinnt
  und wird unverändert vom Loader geladen. Lightbox-/Markierungslogik bleibt
  app-lokal; sichtbares Verhalten (URLs, Fehlermeldungen) identisch. Tests:
  `tests/shared-pdfjs-loader.test.mjs` neu,
  `tests/pdf-lightbox.test.mjs`/`tests/shared-bundle-runtime.test.mjs` auf den
  echten Bundle-Loader umgestellt (`run-js.mjs` mit `--experimental-vm-modules`),
  `UiContractTest`/`PdfJsAssetContractTest` mit Loader-Vertrag;
  `php tests/run.php` und `node tests/run-js.mjs` grün.

- Migration auf das zentrale Kategorie-A-Modul `SuiteNavigation` aus `flz_shared` 0.5.0 (orgsuite-SuiteMenuCapability-Consumer-Regel Simon 2026-12-01): Vendor-Bundle `vendor/flz-shared` neu gebaut (Lock-Version 0.5.0, inkl. `SuiteNavigation/StandaloneNavigationListener` und `SuiteMenuReader` mit korrekter NC-Schnittstelle `OCP\INavigationManager`, `TYPE_APPS === 'link'`). `lib/Listener/StandaloneNavigationListener.php` ist jetzt eine dünne Subklasse des Vendor-Listeners (app-lokal nur App-ID `flzrecruitment`, Suite `flz` und der exakte Navigationseintrag: id/app `flzrecruitment`, Order 84, Name „Recruitment“, Route `flzrecruitment.page.index`); die DI-Registrierung in `Application.php` übergibt die Parameter inkl. `OCP\Capabilities\ICapabilitiesManager` für den Vendor-`SuiteMenuReader`. Ein app-lokaler `SuiteMenuGateway` existierte nicht. Tests auf die Vendor-Klassen umgebogen (`tests/StandaloneNavigationListenerTest.php` mit allen Szenarien inkl. `menu_apps.flz`-Fallback, Strukturtest `tests/Ui/StandaloneNavigationListenerCapabilityTest.php`); `php tests/run.php` und `node tests/run-js.mjs` grün.
- Reale Bewerbungspostfächer angebunden (RECR-MAIL-INBOX): Admin-Eingangskonfiguration
  für Kopano und IMAP-Standard unter `Verwaltung → Filzmann Recruitment` mit
  Verbindungstest, manuellem Abruf und Kopano-Servervorgabe. Secrets liegen
  ICrypto-verschlüsselt mit sensitivem Flag im `IAppConfig`, nie in UI, Antworten
  oder Logs. IMAP-Empfangsadapter über öffentliche Protokollschnittstellen
  (`lib/Mail/`), `InboundMailboxFetchJob` (15 Minuten) mit UID-Watermark und
  UIDVALIDITY-Rescan, Import über die bestehende validierende
  `MailInboxService`-Grenze. Admin-Routen nur für native Nextcloud-Admins,
  CSRF-geschützt. Processing-Katalog um Zugangsdaten und Abrufzustände ergänzt.
- Sicherheitskorrektur: Die lokale PDF-Textextraktion legt Ein- und Ausgabe
  vor dem Prozessstart mit Modus 0600 in einem privaten 0700-Verzeichnis an.
  Damit hängt die Vertraulichkeit extrahierter Bewerbungsdaten nicht mehr von
  einer restriktiven Prozess-Umask ab; Erfolg und Fehlerpfade entfernen die
  temporären Dateien samt Arbeitsverzeichnis.

- Die interne Selbstauskunft leitet Retention und Zugriffskategorien je
  Datenklasse aus dem kanonischen Processing-Katalog ab. Sie unterscheidet
  beschlossene Fristen von ausstehender Ausführung und behauptet keinen
  pauschalen fachlichen Zugriff nativer Administrationskonten.

- L10N-Migration (ZM-06): sichtbare Texte über Nextcloud-l10n (deutsche Quelltexte, Kataloge `l10n/en.*` + `l10n/en_GB.*`), inkl. `tests/Ui/L10nCatalogContractTest.php` und `docs/l10n-inventory.md`.

- Der authentifizierte lokale HTTPS-Smoke meldet CLI-Fehler zuverlässig mit
  Exit 1 und datensparsamer Fundstelle statt stillem Exit 0. Die
  Organisationsprobe prüft zusätzlich die öffentliche Serverauflösung.
- Die vier isolierten VM-Smokes verwenden ihre absoluten JavaScript-Quellpfade
  auch als VM-Dateinamen, damit c8 die ausgeführten Dateien eindeutig zuordnet.
- Organigrammrollen und Recruitment-Berechtigungen getrennt: sechzehn
  operative Rechte sind standardmäßig `staff_hr` zugeordnet und durch
  `Datenschutzbeauftragte` über eine zugängliche Checkbox-Matrix konfigurierbar.
  Das neue Recht `Erstbegleitungsakte lesen` bleibt zusätzlich auf EB,
  eigenen Bereich, freigegebene Akte und aktive Erstbegleitungsfreigabe
  begrenzt. Die frühere technische Erstbegleitungsgruppe entfällt.
- Individuelle Vertretungen können durch Personalreferat und
  `Datenschutzbeauftragte` für fünfzehn operative Rechte mit explizitem Scope
  gepflegt werden. Die Verwaltung weiterer Vertretungen bleibt als Schutz vor
  rekursiver Rechteausweitung selbst nicht delegierbar. Beide Rollen verwalten außerdem den zeitlich
  begrenzten Admin-Vollzugriff; native Administration allein erteilt weiterhin
  keine Fachrechte.
- Nextcloud 35.0.1 durch Fresh Install, Upgrade 34→35 sowie Provider-,
  Berechtigungs-, Runtime-, UI-/API- und Asset-Smokes nachgewiesen und den
  unterstützten Bereich auf die lückenlosen Hauptversionen 33 bis 35
  erweitert. Der Permission-Provider-Listener erfüllt nun Nextclouds
  öffentlichen `IEventListener`-Vertrag; die Berechtigungssemantik bleibt
  unverändert. Nextcloud 36 bleibt ungeprüft.
- Den internen LocalBase-Organisationsservice durch einen app-lokalen, lazy
  aufgelösten Consumer des öffentlichen `flz_organization`-V1-Vertrags ersetzt.
  LocalBase ist keine zweite Organisationsquelle. Fehlende, deaktivierte, alte,
  inkompatible, ungültige und fehlerhafte Provider liefern keine
  Organisationsrechte; unabhängige aktive Adminfreigaben sowie globale und
  einzelaktenbezogene Vertretungen bleiben erhalten, während Bereichsrechte
  fail-closed bleiben. Der Runtime-Smoke konsumiert dieselbe öffentliche
  Providergrenze und verändert keine fremde Organisationskonfiguration.
- Die app-lokale Admin-Vollzugriffssteuerung aus dem technischen Adminbereich
  in die rollenabhängige Recruitment-Fachoberfläche verschoben. Nur
  `Datenschutzbeauftragte` können Historie lesen sowie Freigaben für aktuelle
  native Administrationskonten erteilen oder widerrufen; native Administration
  allein, gewöhnliche Konten und manipulierte Ziele bleiben mutationsfrei
  abgewiesen. Sichere Hinweis- und Direktlinkregeln sowie Datenschutz- und
  Berechtigungsprojektionen wurden daran angeglichen.
- Die reguläre Bewerbungsakten-Aufbewahrung auf höchstens sechs Monate nach
  Verfahrensabschluss festgelegt und den freiwilligen Bewerberpool als
  getrennte, zwölfmonatige, versioniert einwilligungsgebundene Verarbeitung
  mit relevanten Unterlagen, unmittelbarem Widerruf und ausschließlich
  manuell ausgelöstem Stellenhinweis präzisiert; BQ-Daten bleiben davon
  vollständig getrennt.
- Das app-lokal gebündelte PDF.js als kanonische CycloneDX-Komponente mit
  Paketquelle, Integrität, Runtime-Scope und vollständigem Bundle-Hash für
  SBOM- und Security-Scanner-Nachweise erfasst.
- Einen app-eigenen Processing-Metadata-Katalog für Bewerbungsakte,
  Interviews/BQ, Posteingang/Dokumente, Einstellungsfreigabe, Statusmail,
  Bewerberpool und temporäre Adminfreigaben über den V1-Vertrag des
  Datenschutz-Centers veröffentlicht.
- Nextcloud 33.0.7 bis 34.0.2 durch Fresh Install und Upgrade 33→34 mit
  App-Suiten, DI-/Registrierungs-, API-, Rechte-, HTTPS-, Asset- und UI-Smokes unterstützt.
- Optionale Poppler-/Ghostscript-Textextraktion von festen Hostpfaden gelöst
  und an die tatsächliche `PATH`-Fähigkeit des PHP-Prozesses gebunden.
- Erfolgs-, Ausfall-, Timeout-, Größenlimit- und Temp-Datei-Grenzen sowie den
  unveränderten Mail-/Originalimport ohne PDF-Engine reproduzierbar geprüft.
- Dokumentations- und Steuerungsstruktur vereinheitlicht; abgeschlossene
  Umsetzungspakete aus der Roadmap entfernt.

## 0.11.0-rc.19

- Person und Bewerbung direkt aus einer neuen oder unklaren Eingangsnachricht
  für eine aktive Stelle kontrolliert anlegbar gemacht; Personendaten bleiben
  vor dem Speichern korrigierbar und weitere Vorschläge einzeln bestätigbar.
- Person, Bewerbung, leere bestätigte Zielfelder, Nachrichtenzuordnung und
  Audit in einer Transaktion zusammengeführt; fremde Stellen, unzulässige
  Zustände und veraltete Versionen bleiben ohne Teilobjekte.
- Den neuen CSRF-geschützten Schreibpfad serverseitig gemeinsam durch globale
  Posteingangsberechtigung und `edit_applications` begrenzt.

## 0.11.0-rc.18

- Wunschstunden-Vorschläge beim Zuordnen als korrigierbaren Einzelwert oder
  Von-bis-Bereich auswählbar gemacht und ausschließlich in eine noch leere
  Bewerbungsangabe übernommen.
- Mailübernahme und Bewerbungsanlage auf dieselbe Fachregel für Werte größer
  als null bis höchstens 80 Stunden, geordnete Bereiche und die
  Einzelwertnormalisierung gleicher Grenzen zusammengeführt.

## 0.11.0-rc.17

- Vorerfahrung und Deutschniveau aus Eingangsnachrichten ebenfalls einzeln
  auswählbar, korrigierbar und ausschließlich in leere Bewerbungsfelder
  übernehmbar gemacht.
- Die gemeinsame Wertgrenze für Mail- und PDF-Übernahmen normalisiert
  Deutschniveaus auf A1 bis C2, `native` oder `not_assessed` und weist
  ungültige Werte vor der atomaren Zuordnung ab.

## 0.11.0-rc.16

- Beim Zuordnen einer Eingangsnachricht Kontakt-, Wohnort- und
  Eintrittsvorschläge einzeln auswählbar und vor der Übernahme korrigierbar
  gemacht; nicht markierte Werte werden verworfen.
- Bestätigte Vorschläge serverseitig auf tatsächlich erkannte und für die
  Vertragsvorbereitung freigegebene Felder begrenzt; ungültige oder
  manipulierte Werte werden ohne Zuordnungs- oder Datenmutation abgewiesen.

## 0.11.0-rc.15

- Bewerberpool-Grundkonfiguration wieder in das Recruitment-Modul eingeordnet
  und für Personalreferat sowie Nextcloud-Admins über die nicht delegierbare
  Fähigkeit `manage_candidate_pool` freigegeben.
- Bewerberpool aus dem nativen Nextcloud-Adminabschnitt entfernt; dort bleiben
  ausschließlich Mail-Testmodus, technische Lebenslaufextraktion und
  strukturelle Erstbegleitungsgruppe.
- Lokale Verwaltung der Basisqualifikationen sichtbar als Übergangslösung bis
  zur Anbindung einer eigenständigen BQ-Planer-App gekennzeichnet.

## 0.11.0-rc.14

- Systemweite Grundkonfiguration für Mail-Testmodus, Bewerberpool,
  Lebenslaufextraktion und Erstbegleitungsgruppe in einen eigenen nativen
  Nextcloud-Adminabschnitt „Filzmann Recruitment“ verschoben.
- Den operativen Recruitment-Einstellungsbereich auf die durch das
  Personalreferat pflegbaren Interviewfragen, Mailvorlagen und delegierten
  Berechtigungen reduziert; die bestehenden serverseitigen Admin-Grenzen
  bleiben unverändert.

## 0.11.0-rc.13

- Sichtbare E-Mail-Links öffnen durchgängig in einem neuen Browser-Tab und
  trennen den neuen Kontext mit `noopener noreferrer` vom Recruitment-Fenster.
- Reguläre Statuswege zum Überspringen des Kurzfragebogens ergänzt; die neuen
  Kanten erhalten beim Upgrade deaktivierte Mailregeln mit wiederverwendeten
  Vorlagen.
- Personalreferat und Nextcloud-Administration können im Status-Dropdown nach
  ausdrücklicher Sicherheitsabfrage vom Regelprozess abweichen. Die nicht
  delegierbare Ausnahmeberechtigung wird serverseitig geprüft und der
  abweichende Übergang auditiert; Einstellungsfreigabe und BQ-Schutz bleiben
  verbindlich.

## 0.11.0-rc.12

- Textbasierte PDF-Lebensläufe beim Mailimport lokal und ohne KI über
  `pdftotext` beziehungsweise Ghostscript ausgelesen und konservativ nach
  Standardfeldern durchsucht.
- Datenextraktion als admin-geschützte Einstellung mit sichtbarem
  Laufzeitwerkzeug ergänzt; ein künftiges lokales Server-Modell wird bereits
  als noch nicht verfügbare Alternative ausgewiesen und kann nicht aktiviert
  werden.
- Stichwortvarianten für Name, Telefon, Wohnort, Wunschstunden,
  Verfügbarkeit, Berufserfahrung und Deutschniveau mit getrenntem
  Herkunftsnachweis ergänzt.

## 0.11.0-rc.11

- Sichtbare Bewerber-, Vertrags- und Absender-E-Mail-Adressen als sichere
  `mailto:`-Links sowie Telefonnummern als normalisierte `tel:`-Links für
  AGFEO Dashboard und andere registrierte Telefonsoftware ausgegeben.
- Steuerzeichen in Mailadressen, unplausible Telefonnummern und nicht
  unterstützte Zeichenfolgen von der Protokollverlinkung ausgeschlossen.

## 0.11.0-rc.10

- Fehlende Namensvorschläge in bereits importierten Nachrichten idempotent
  mit derselben konservativen Erkennung nachgezogen; vorhandene Namen bleiben
  unverändert und Nachrichtenrevisionen werden aktualisiert.

## 0.11.0-rc.9

- Fehlende Namen kontrolliert aus Selbstvorstellungen, Grußsignaturen,
  Absender-Anzeigenamen oder eindeutig personenbezogenen Adressbestandteilen
  abgeleitet.
- Rollenadressen, Ziffern, Einzelbegriffe und typische Teambezeichnungen von
  der Namensableitung ausgeschlossen.

## 0.11.0-rc.8

- Alle vier Demo-Bewerbungen idempotent mit den Vertragsfeldern vorbelegt,
  die bei einer Mailzuordnung übernommen werden: Anrede, Titel soweit
  vorhanden, private E-Mail, Telefon, Eintrittsdatum und Ort.

## 0.11.0-rc.7

- Anrede, Titel, private Kontaktadresse, Telefonnummer, Eintrittsdatum und Ort
  beim Zuordnen einer Eingangsmail in bislang leere Vertragsfelder übernommen;
  bestehende Werte werden nicht überschrieben.
- Vertrags- und LoBu-Bereiche auf eine kompakte Leseansicht mit explizitem
  Bearbeitungsmodus umgestellt.
- Anrede, Titel, Versicherungsart und Steuerklasse als validierte Auswahlen
  sowie übrige Eingaben mit inhaltsgerechten Typen und Längen umgesetzt.

## 0.11.0-rc.6

- Alle Übergänge nach `withdrawn` auf eine gemeinsame, wiederverwendbare
  Mailvorlage konsolidiert und die Regelpflege um eine Vorlagenauswahl ergänzt.
- `Zurückgezogen` aus dem Kartenboard entfernt und als rote Aktion mit
  Bestätigungsabfrage umgesetzt.
- Vertragserstellung und sensible LoBu-Daten serverseitig ab
  `approved_for_hire` getrennt; Personalreferat und BQ erhalten keinen
  vorzeitigen Zugriff.
- Vertragsdauer, Entgeltgruppe, Stunden, Urlaub und Arbeitsort an der Stelle
  verankert; KAPOVAZ für Assistenz und Festgehalt für alle übrigen
  Berufsgruppen abgeleitet. Freies Gehalt und Währung aus der Oberfläche
  entfernt.
- Mail- und normalisierten Lebenslauftext gemeinsam in quellmarkierte
  Feldvorschläge für Wunschstunden, Verfügbarkeit, Erfahrung, Deutschniveau
  und Wohnort überführt.

## 0.11.0-rc.5

- Datenschutzgerechtes Bewerberpool-Paket mit dokumentierter Einwilligung, Widerruf, Fristablauf, interner Wiedervorlage und transparenten Stellenhinweisen ergänzt.
- Demo-Antwort-Bubbles auf den Inhalt der jeweiligen Interviewfrage zugeschnitten.

## 0.11.0-rc.4

- Für alle 35 erlaubten Statusübergänge eigene neutrale Standardvorlagen und
  standardmäßig deaktivierte Versandregeln additiv vorbereitet.
- Mailverwaltung nach Ausgangsstatus und konkreter Statuskante gruppiert;
  Aktivierung, Standardplanung und Vorlagenrevision sind direkt am Übergang
  erreichbar.
- Kleinen tastaturbedienbaren Rich-Text-Editor für Vorlagen und letzte
  Entwurfskorrekturen ergänzt.
- HTML-Mails serverseitig auf einen engen Formatwortschatz begrenzt und für
  jeden Versand automatisch um eine Klartextalternative ergänzt.
- Bestehende Klartextvorlagen und -entwürfe durch additive Formatsnapshots
  ohne inhaltliches Überschreiben kompatibel gehalten.
- Alle 23 neutralisierten Demo-Interviewfragen mit je drei aktiven,
  idempotent ergänzten Antwort-Bubbles ausgestattet.
- Interviewfragen, Mailvorlagen und Berechtigungen aus der täglichen
  Hauptnavigation in ein capability-gebundenes Einstellungsmenü verschoben.

## 0.11.0-rc.3

- Stellenanlage auf Berufsgruppe, fachlich passende FLZ-Organisationsgruppen
  und eine darin begrenzte Nextcloud-Benutzersuche vereinfacht.
- Verantwortliche Personen serverseitig auf Mitglieder der ausgewählten,
  für die Berufsgruppe zulässigen Gruppen beschränkt.
- Basisqualifikation als abgeleitete Pflicht für jede Assistenz-Stelle
  festgelegt und für alle anderen Berufsgruppen ausgeschlossen; die freie
  BQ-Kennzeichnung in Oberfläche und Service entfällt.

## 0.11.0-rc.2

- Kartenansicht als Standard des Bewerbungsarbeitsplatzes festgelegt.
- Versionierte Mailvorlagen, Textblöcke und aktivierbare Regeln je zulässigem
  Statusübergang für Personalreferent*innen ergänzt.
- Bearbeitbare Entwürfe atomar mit Statuswechseln erzeugt und Betreff, Text
  sowie Zieladresse bis zur ausdrücklichen Freigabe korrigierbar gemacht.
- Sofortversand, frei terminierte Zustellung und Planung für den kommenden
  Montag über eine eindeutige Outbox mit kontrollierten Wiederholungen ergänzt.
- Zentralen administrativen Testmodus mit serverseitiger Umleitung an eine
  validierte Standardadresse und getrennten Empfänger-Snapshots ergänzt.
- Neue Kommunikationsdaten in den bestehenden Datenschutz-Provider aufgenommen
  und PHP-Tests vollständig auf den zentralen App-Autoloader umgestellt.
- Versandjob bei Upgrades bestehender Installationen zusätzlich idempotent über
  Nextclouds öffentliche Jobliste registriert.

## 0.10.0-rc.1

- Subjectgebundene persönliche Datenauskunft für sämtliche internen Nextcloud-UID-Bezüge in Recruiting-Aktivitäten ergänzt.
- Bewerberakten ohne sicher authentifizierte Zuordnung bewusst ausgeschlossen; eine bloße E-Mail-Übereinstimmung wird nicht als Identitätsnachweis verwendet.
- PHP-Tests auf einen zentralen app-lokalen Autoload-Bootstrap umgestellt.

## 0.9.0

- Eingebettete Browser-PDF-Vorschau durch eine große, tastaturbedienbare
  Lightbox mit app-lokal gebündeltem PDF.js 6.2.108 ersetzt.
- Textauswahl, grafische Bereichsmarkierung und manuelle Fundstellenerfassung
  mit Seite, normierten Rechtecken und Quelltext ergänzt.
- PDF-Fundstellen kontrolliert mit Vorerfahrung, Deutschniveau, Geburtsdatum,
  Geburtsort oder dem freien Bewerbungskommentar verknüpfbar gemacht.
- Bestehende strukturierte Werte gegen stilles Überschreiben geschützt und
  Inhalte des freien Kommentars verlustfrei angehängt.
- Feldänderung und unveränderlichen Herkunftsnachweis atomar, versioniert und
  bei Requestwiederholung idempotent persistiert.
- Feldverknüpfungen zusätzlich zu Bewerbungsscope und `manage_documents` mit
  dem jeweiligen Bewerbungs- oder Vertragsstammdatenrecht abgesichert.

## 0.8.0

- Geschützte Inline-Vorschau validierter PDF-Bewerbungsunterlagen innerhalb
  des jeweiligen Posteingangs- oder Bewerbungsscope ergänzt.
- PDF-Inhalt vor jeder Ausgabe gegen den beim Import gespeicherten SHA-256-Wert
  geprüft und mit privaten, nicht cachebaren Antwortheadern ausgeliefert.
- Append-only Dokumentkommentare als freie Notiz oder mit Seiten- und
  Spaltenanker ergänzt; Original-PDFs bleiben unverändert.
- Kommentarzugriff serverseitig nach Bewerbungsakte und eigener
  `manage_documents`-Fähigkeit getrennt; reine Leseberechtigte können keine
  Kommentare schreiben.
- Wiederholte Kommentarrequests über einen Client-Schlüssel idempotent
  gemacht und ungültige Dokumentpfade, Seiten und Spalten abgewiesen.
- Bearbeitbare, vorlagenbasierte Mailentwürfe bei Statuswechseln einschließlich
  Textblöcken und Freitext als nächstes Kommunikationspaket präzisiert.

## 0.7.0

- App-privaten Bewerbungsposteingang mit unveränderlichen Original-Mailtexten, PDF-Anhangsmetadaten, stabilen Importzuständen und Zuordnungsaudit ergänzt.
- Nachrichten anhand externer Message-ID und Inhaltsfingerprint wiederholbar importierbar gemacht; identische Importe erzeugen weder zweite Nachricht noch zweite Datei.
- PDF-Anhänge vor jeder Mutation auf Typ, Signatur, Anzahl und Größe geprüft und unter ausschließlich serverseitig erzeugten Hashpfaden in Nextcloud-AppData gespeichert.
- Unzugeordneten Eingang auf Personalreferat, Nextcloud-Administration und globale Vertretungen mit `edit_applications` begrenzt; bereichs- oder fallgebundene Vertretungen erhalten erst nach Zuordnung ihren jeweiligen Bewerbungsscope.
- CSRF-geschützte Zuordnungs- und Ignorieraktionen sowie scoped lesbare Eingangsnachrichten in der Bewerbungsakte ergänzt.
- Wiederholbaren, zugangsdatenfreien `flzrecruitment:inbox:seed`-Befehl mit zwei synthetischen Mails und PDFs ergänzt.
- Reale Mailbox-Anbindung, Hintergrundabruf, PDF-Abruf/Vorschau und Aufbewahrungsautomatik bleiben getrennte Folgepakete.

## 0.6.1

- Unverbindliche Wunschwochenstunden können neben einem einzelnen Circa-Wert auch als validierter Von-bis-Bereich erfasst und angezeigt werden.
- Die Tabellenansicht bietet den Statuswechsel nun unmittelbar und tastaturbedienbar über denselben serverseitig kontrollierten Übergangspfad wie die Kartenansicht an.
- Der Bewerbungsarbeitsplatz filtert zusätzlich nach Bürobereich, Zuständigkeit und inklusivem Eingangszeitraum und sortiert ohne Datenmutation nach Eingang, Person, Stelle oder Prozessreihenfolge.

## 0.6.0

- Unverbindliche gewünschte Wochenstunden als eigene Bewerbungsangabe ergänzt und von den verbindlichen Vertragsstunden getrennt.
- Stellen um stabile Berufsgruppen ergänzt; Basisqualifikation und KAPOVAZ serverseitig auf Assistenz begrenzt.
- Vertragsbereich mit den Beschäftigungsformen geringfügig, sozialversicherungspflichtig, studentisch und sonstige sowie Vertragsdauer, Arbeitszeitmodell, Entgeltgruppe und Tarifstufe strukturiert.
- Familienstand aus aktiver Erfassung und Projektion entfernt; vorhandene Altdaten werden beim Lesen ausgeblendet und nicht destruktiv gelöscht.
- Kartenansicht um serverseitig kontrolliertes Drag-and-drop zwischen zulässigen Statusspalten sowie eine gleichwertige Tastaturaktion erweitert.
- Bereitgestellten Haustarifvertrag als fachliche Vertragsgrundlage dokumentiert, ohne zeitabhängige Entgeltwerte automatisch fortzuschreiben.

## 0.5.0

- Wiederholbaren `flzrecruitment:demo:seed`-Befehl mit synthetischer Assistenz-Stelle, E-Mail-Bewerbungen, BQ-Fall, Vertragsstammdaten und Interviewvorlage ergänzt.
- Anlageformulare über tastaturbedienbare Dialog-Overlays erreichbar gemacht; manuelle Bewerber*innen- und Bewerbungsanlage als Ausnahme zum späteren E-Mail-Eingang gekennzeichnet.
- Ersten Bewerbungsarbeitsplatz mit gleichwertiger Tabellen- und Kartenansicht sowie Suche, Stellen- und Statusfiltern ergänzt.
- Technische Eingangskanäle in der Oberfläche fachlich verständlich als E-Mail-Eingang, manuelle Ausnahme, Empfehlung oder sonstiger Kanal bezeichnet.
- Datenschutzarmen Mailfeld-Extraktor für beschriftete Websiteformular-Zeilen und eindeutige Kontaktadressen in freien Klartextmails ergänzt; Berufsrichtungen bleiben Zuordnungsvorschläge und PDF-Anhänge bewusst außerhalb dieses vorbereitenden Bausteins.
- Anlage-Overlays gegen kollidierende Nextcloud-Dialogstile abgesichert, sodass insbesondere „Bewerbung manuell anlegen“ geschlossen startet und zuverlässig geschlossen werden kann.

## 0.4.0

- Ersten manuellen Basisqualifikationsprozess für gekennzeichnete Assistenz-Stellen ergänzt.
- BQ-Durchläufe mit Zeitraum und sichtbarer Bezeichnung `BQ MM/YY` sowie versionierte Zuordnungen und einfache Ergebnisse eingeführt.
- Lohnzugriff ab BQ-Zuordnung auf die Vertragsstammdaten begrenzt und bei Abbruch, Nichtteilnahme oder fehlender Eignung sofort beendet.
- BQ-Verwaltung ausschließlich für Personalreferat und Nextcloud-Administration sowie Einstellungsfreigabe erst nach dem Ergebnis „geeignet“ serverseitig abgesichert.

## 0.3.0

- Gemeinsames LocalBase-Organisationsmodell mit getrennten Rollen für Finanzen und Lohn angebunden.
- Personalreferat, Lohn, granulare Vertretungen und bereichsgebundene Erstbegleitungen serverseitig abgesichert.
- Einstellungsfreigabe mit verpflichtendem Bürobereich sowie manuell beendbarer Erstbegleitungsfreigabe ergänzt.
- Datensparsame Vertragsvorbereitung mit validierten Einstellungsstammdaten und eigenem Berechtigungsaudit ergänzt.

## 0.2.3

- Filzmann Recruitment in den versionierten FLZ-Produktkatalog aufgenommen.
- Katalogisierte Standalone-Navigation und gemeinsamen OrgSuite-Menühost ergänzt.
- Aufnahme in das vollständige Filzmann Nextcloud Plugins-Archiv und ein eigenes Produktpaket vorbereitet.

## 0.2.2

- App-ID konsistent auf `flzrecruitment` umgestellt, ohne PHP-Namespace oder Tabellenpräfix zu verändern.
- Ersten Stellen-, Personen-, Bewerbungs- und Interviewprozess abgesichert.
