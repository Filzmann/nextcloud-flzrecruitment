<?php
// Admin-Access-Overlay als shared UI-Element (flz_shared php-runtime, ADR 0004).
// Texte, IDs und Klassen bleiben app-spezifisch und werden hier als Config uebergeben.
echo \OCA\FlzRecruitment\Vendor\Filzmann\Shared\Ui\AdminAccessOverlay::render([
    'id_prefix' => 'recr',
    'title' => 'Zeitlich begrenzter Admin-Vollzugriff',
    'close_label' => 'Schließen',
    'warning_html' => '<p><strong>Kein fachlicher Admin-Vollzugriff.</strong></p><p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Es fehlt eine aktive app-lokale Freigabe.</p><p>Freigaben können Mitglieder des Personalreferats oder der Gruppe Datenschutzbeauftragte erteilen oder widerrufen, höchstens für 24 Stunden.</p>',
    'section_class' => 'flzrecruitment-admin-card flzrecruitment-access-card flz-box',
    'manage_heading' => 'Freigabesteuerung',
    'manage_text' => 'Mitglieder des Personalreferats oder der Gruppe Datenschutzbeauftragte dürfen aktuellen Nextcloud-Administrationskonten einen fachlichen Vollzugriff erteilen. Maximal 24 Stunden sind zulässig.',
    'field_uid_label' => 'Admin-Benutzerkennung',
    'field_duration_label' => 'Dauer ',
    'duration_options' => ['60' => '1 Stunde', '240' => '4 Stunden', '480' => '8 Stunden', '1440' => '24 Stunden'],
    'field_enabled_label' => 'Vollzugriff für diesen Zeitraum aktivieren',
    'submit_label' => 'Freigabe aktivieren',
    'button_class' => 'primary',
    'status_class' => 'flzrecruitment-admin-status',
    'table_wrap_class' => 'flzrecruitment-table-scroll flz-table-wrap',
    'table_wrap_extra_attrs' => ' tabindex="0" role="region" aria-label="Protokollierte Admin-Vollzugriffszeiträume"',
    'table_class' => 'flz-table',
    'table_caption' => 'Protokollierte Admin-Vollzugriffszeiträume',
    'table_headers' => ['Ziel-Admin', 'Freigegeben von', 'Von', 'Geplant bis', 'Tatsächlich bis / Status', 'Aktion'],
    'table_loading' => 'Freigaben werden geladen.',
], (bool)($_['showMissingAdminGrant'] ?? false), (bool)($_['canManageAdminAccess'] ?? false));
