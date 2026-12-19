<?php

declare(strict_types=1);

use OCP\Util;

Util::addStyle('flzrecruitment', 'style');
Util::addScript('flzrecruitment', 'shared/app-shell');
Util::addScript('flzrecruitment', 'shared/components');
Util::addScript('flzrecruitment', 'shared/api-client');
Util::addScript('flzrecruitment', 'modules/api');
Util::addScript('flzrecruitment', 'shared/overlay');
Util::addScript('flzrecruitment', 'admin-access');
if ($_['hasRecruitmentAccess'] ?? false) {
    Util::addScript('flzrecruitment', 'modules/bubble-text');
    Util::addScript('flzrecruitment', 'modules/ui-data');
    Util::addScript('flzrecruitment', 'modules/contact-links');
    Util::addScript('flzrecruitment', 'modules/application-workbench');
    Util::addScript('flzrecruitment', 'modules/settings-navigation');
    Util::addScript('flzrecruitment', 'modules/dialog-overlay');
    Util::addScript('flzrecruitment', 'shared/pdfjs-loader');
    Util::addScript('flzrecruitment', 'modules/pdf-lightbox');
    Util::addScript('flzrecruitment', 'modules/sanitize-html');
    Util::addScript('flzrecruitment', 'modules/rich-text-editor');
    Util::addScript('flzrecruitment', 'shared/tabs');
    Util::addScript('flzrecruitment', 'main');
}
?>
<main id="flzrecruitment-app" class="flzrecruitment-app flz-app-shell" aria-labelledby="flzrecruitment-title">
<?php require __DIR__ . '/partials/frontend/header.php'; ?>

    <?php if ($_['showMissingAdminGrant'] ?? false): ?>
<?php require __DIR__ . '/partials/frontend/panel-access-notice.php'; ?>
    <?php endif; ?>

    <?php if ($_['hasRecruitmentAccess'] ?? false): ?>
<?php require __DIR__ . '/partials/frontend/view-content.php'; ?>
    <?php endif; ?>

    <?php if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false)): ?>
<?php require __DIR__ . '/partials/frontend/admin-access-overlay.php'; ?>
    <?php endif; ?>
</main>
