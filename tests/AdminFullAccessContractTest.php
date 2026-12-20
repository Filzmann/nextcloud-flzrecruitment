<?php
declare(strict_types=1);
$root=dirname(__DIR__);$adminTemplate=(string)file_get_contents($root.'/templates/admin.php');$appTemplate=flzrecruitment_template_source($root);
// Das Admin-Access-Overlay wird als shared UI-Element (flz_shared) gerendert;
// die Overlay-internen Marker werden am gerenderten Partial geprueft.
// (Der gebündelte Vendor-Autoloader ist bereits zentral ueber tests/bootstrap.php geladen.)
$_['showMissingAdminGrant']=true;$_['canManageAdminAccess']=true;
ob_start();require $root.'/templates/partials/frontend/admin-access-overlay.php';$overlayHtml=(string)ob_get_clean();
$adminScript=(string)file_get_contents($root.'/js/admin.js');$accessScript=is_file($root.'/js/admin-access.js')?(string)file_get_contents($root.'/js/admin-access.js'):'';$bundleOverlay=is_file($root.'/js/shared/overlay.js')?(string)file_get_contents($root.'/js/shared/overlay.js'):'';$pageController=(string)file_get_contents($root.'/lib/Controller/PageController.php');$routes=(string)file_get_contents($root.'/appinfo/routes.php');
foreach(['recr-full-access-form','recr-full-access-enabled','recr-full-access-history','Maximal 24 Stunden']as$contract){if(!str_contains($overlayHtml,$contract))throw new RuntimeException("Rollenabhängige Fachapp-Steuerung fehlt im gerenderten Overlay: {$contract}");if(str_contains($adminTemplate,$contract))throw new RuntimeException("Steuerung liegt noch im technischen Adminbereich: {$contract}");}
foreach(['adminFullAccess','activateAdminFullAccess','revokeAdminFullAccess']as$contract)if(!str_contains($accessScript,$contract))throw new RuntimeException("UI-Vertrag fehlt im Bootstrap: {$contract}");
foreach(['/api/admin/full-access','durationMinutes','targetUid']as$contract)if(!str_contains($routes.(string)file_get_contents($root.'/js/modules/api.js'),$contract))throw new RuntimeException("API-Vertrag fehlt: {$contract}");
foreach(['canManageAdminAccess','showMissingAdminGrant','showAdminAccessLink','hasRecruitmentAccess']as$contract)if(!str_contains($appTemplate.$pageController,$contract))throw new RuntimeException("Rollenprojektion fehlt: {$contract}");
if(str_contains($adminScript,'initFullAccess'))throw new RuntimeException('Technisches Adminskript initialisiert fachliche Freigabe.');if(!str_contains($routes,"'verb' => 'DELETE'"))throw new RuntimeException('Widerrufroute fehlt.');
$overlayId='recr-admin-access-overlay';
foreach(['id="'.$overlayId.'"','role="dialog"','aria-modal="true"','recr-admin-access-overlay-close','class="flz-shared-overlay"']as$contract)if(!str_contains($overlayHtml,$contract))throw new RuntimeException("Overlay-Vertrag fehlt im gerenderten Overlay: {$contract}");
foreach(['id="recr-admin-grant-warning"','aria-haspopup="dialog"','aria-controls="'.$overlayId.'"','aria-expanded']as$contract)if(!str_contains($appTemplate,$contract))throw new RuntimeException("Warn-Trigger-Vertrag fehlt in der Vorlage: {$contract}");
if(str_contains($appTemplate,'<details class="recr-admin-grant-warning"'))throw new RuntimeException('Warn-Icon ist noch als aufklappbares details-Element umgesetzt.');
if(str_contains($appTemplate,'href="#recr-full-access"'))throw new RuntimeException('Veralteter Anchor-Verweis auf die Freigabesteuerung ist noch vorhanden.');
$overlayPos=strpos($overlayHtml,'id="'.$overlayId.'"');$sectionPos=strpos($overlayHtml,'recr-full-access-form');$warningPos=strpos($overlayHtml,'Kein fachlicher Admin-Vollzugriff.');
if($overlayPos===false||$sectionPos===false||$warningPos===false||$overlayPos>=$sectionPos||$overlayPos>=$warningPos)throw new RuntimeException('Warnung und Freigabesteuerung liegen nicht innerhalb des Overlays.');
if(!str_contains($accessScript,$overlayId)||!str_contains($accessScript,'AdminAccessOverlay'))throw new RuntimeException("Overlay-Steuerung fehlt im JS: {$overlayId}");
foreach(['AdminAccessOverlay','Overlay','Escape','aria-expanded','data-open-admin-access','flz-shared-overlay','flz-shared-warn-trigger','Widerrufen','hidden']as$contract)if(!str_contains($bundleOverlay,$contract))throw new RuntimeException("Geteiltes Overlay-Bundle fehlt: {$contract}");
foreach(["addScript('flzrecruitment', 'shared/overlay')",'class="flz-shared-warn-trigger"']as$contract)if(!str_contains($appTemplate,$contract))throw new RuntimeException("Overlay-Vertrag fehlt in der Vorlage: {$contract}");echo "Filzmann Recruitment admin full access overlay contract tests passed\n";
