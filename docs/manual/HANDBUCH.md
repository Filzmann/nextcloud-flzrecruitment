# Filzmann Recruitment

Filzmann Recruitment unterstützt einen strukturierten, nachvollziehbaren
Bewerbungsprozess: Stellen, Personen, Bewerbungen, Interviewvorlagen und
-instanzen, kontrollierte Bewerbungsstatus, Vertragsstammdaten und bereichsgebundene
Erstbegleitungen.

## Für Anwenderinnen und Anwender

### Stellen (Hauptansicht)

Die Hauptansicht listet die ausgeschriebenen Stellen. Über die Tabs wechseln Sie zu
Personen, Bewerbungen und Vorlagen.

![Hauptansicht (Stellen) mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Bewerbungen in Karten- und Tabellenansicht (Bedienung)

Im Bewerbungen-Tab sehen Sie alle Bewerbungen als Karten oder in der Tabelle — mit
Status (kontrollierter Bewerbungsstatus), Interviewvorlagen und -instanzen. Der
Unterschied zwischen Karten- und Tabellenansicht ist direkt umschaltbar.

![Bedienung (Bewerbungen) mit synthetischen Demo-Daten](screenshots/bedienung.png)

## Für Administratorinnen und Administratoren

### Einrichtung

Aktivieren Sie die App; Laufzeitbasis ist `flz_organization` (V1-Vertrag für
Organisation und Autorisierung). Berechtigungen für Personalreferat und Bereiche
kommen aus dem öffentlichen Organisationsvertrag.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ flzrecruitment:demo:seed` (plus `flzrecruitment:inbox:seed` für die Inbox) /
`occ flzrecruitment:demo:cleanup`; zentral (de-)aktivierbar über `flz_organization`.

### Querverträge zu anderen Apps

- **flz_organization** liefert Organisations-Snapshot und Autorisierung (V1) —
  es ist ratsam, Recruitment immer mit aktivem Organisationsdienst zu betreiben.
- **flzbqplanung** konsumiert `ApplicationHiredEvent` (V1) für neueingestellte Kräfte.
- **flz_data_protection** bündelt Auskunft/Retention, **flz_permission_matrix** die
  Berechtigungen.

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

- Provider: `ApplicationHiredEvent` (ZM-07, V1) — Event ohne Listener ist No-Op.
- `ProductFamilyCapability` (Version 1.0), Produktfamilie `flz`.
- Consumer des flz_organization-V1-Vertrags; fail-closed ohne Provider.
- Demo-Content-Vertrag DC-01: `flzrecruitment:demo:seed` / `:demo:cleanup` (+ Inbox).
- Regeln siehe `docs/contracts/public-v1-registry.md` (Parent).

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
