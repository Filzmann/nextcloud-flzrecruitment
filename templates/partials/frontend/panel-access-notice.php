        <aside hidden class="flzrecruitment-access-notice" role="status">
            <strong>Für dieses Administrationskonto ist kein zeitlich begrenzter fachlicher Vollzugriff aktiv.</strong>
            <?php if ($_['showAdminAccessLink'] ?? false): ?>
                <button type="button" data-open-admin-access>Freigabesteuerung öffnen</button>
            <?php endif; ?>
        </aside>
