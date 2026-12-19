    <div class="orgsuite-host" data-orgsuite data-suite="flz" data-current-app="flzrecruitment"></div>
    <header class="flzrecruitment-header">
        <div>
            <p class="flzrecruitment-eyebrow">Bewerbungsmanagement</p>
            <div class="recr-title-row"><h1 id="flzrecruitment-title">Filzmann Recruitment</h1><?php if ($_['showMissingAdminGrant'] ?? false): ?><button type="button" id="recr-admin-grant-warning" class="flz-shared-warn-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="recr-admin-access-overlay" aria-label="Fehlender fachlicher Admin-Vollzugriff: Freigabesteuerung im Overlay öffnen"><span aria-hidden="true">⚠</span></button><?php endif; ?></div>
        </div>
        <p id="flzrecruitment-status" class="flzrecruitment-status" role="status"><?php p(($_['hasRecruitmentAccess'] ?? false) ? 'Daten werden geladen …' : 'Freigabesteuerung'); ?></p>
    </header>
