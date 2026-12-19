    <div id="recr-admin-access-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="recr-admin-access-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="recr-admin-access-overlay-title">Zeitlich begrenzter Admin-Vollzugriff</h2>
                <button type="button" id="recr-admin-access-overlay-close" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                    <div class="flz-shared-overlay__warning">
                        <p><strong>Kein fachlicher Admin-Vollzugriff.</strong></p>
                        <p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Es fehlt eine aktive app-lokale Freigabe.</p>
                        <p>Freigaben können Mitglieder des Personalreferats oder der Gruppe Datenschutzbeauftragte erteilen oder widerrufen, höchstens für 24 Stunden.</p>
                    </div>
                <?php endif; ?>
                <?php if ($_['canManageAdminAccess'] ?? false): ?>
                    <section id="recr-full-access" class="flzrecruitment-admin-card flzrecruitment-access-card" aria-labelledby="recr-full-access-heading">
                        <h2 id="recr-full-access-heading">Freigabesteuerung</h2>
                        <p>Mitglieder des Personalreferats oder der Gruppe Datenschutzbeauftragte dürfen aktuellen Nextcloud-Administrationskonten einen fachlichen Vollzugriff erteilen. Maximal 24 Stunden sind zulässig.</p>
                        <form id="recr-full-access-form"><label>Admin-Benutzerkennung <input name="targetUid" required maxlength="64" autocomplete="off"></label><label>Dauer <select name="durationMinutes" required><option value="60">1 Stunde</option><option value="240">4 Stunden</option><option value="480">8 Stunden</option><option value="1440">24 Stunden</option></select></label><label><input id="recr-full-access-enabled" name="enabled" type="checkbox" required> Vollzugriff für diesen Zeitraum aktivieren</label><button type="submit" class="primary">Freigabe aktivieren</button></form>
                        <p id="recr-full-access-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>
                        <div class="flzrecruitment-table-scroll" tabindex="0" role="region" aria-label="Protokollierte Admin-Vollzugriffszeiträume"><table><caption>Protokollierte Admin-Vollzugriffszeiträume</caption><thead><tr><th>Ziel-Admin</th><th>Freigegeben von</th><th>Von</th><th>Geplant bis</th><th>Tatsächlich bis / Status</th><th>Aktion</th></tr></thead><tbody id="recr-full-access-history"><tr><td colspan="6">Freigaben werden geladen.</td></tr></tbody></table></div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
