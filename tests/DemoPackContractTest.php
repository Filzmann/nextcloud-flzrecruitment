<?php

declare(strict_types=1);

use RecruitmentTests\TestRunner;

use function RecruitmentTests\assertTrue;

TestRunner::test('demo pack implements the flz_shared demo content contract V1 end to end', static function (): void {
    $root = dirname(__DIR__);
    $files = [
        'service' => $root . '/lib/Service/RecruitmentDemoPackService.php',
        'seed' => $root . '/lib/Command/SeedDemoCommand.php',
        'cleanupCommand' => $root . '/lib/Command/CleanupDemoCommand.php',
        'controller' => $root . '/lib/Controller/DemoAdminController.php',
        'routes' => $root . '/appinfo/routes.php',
        'info' => $root . '/appinfo/info.xml',
        'application' => $root . '/lib/AppInfo/Application.php',
        'listener' => $root . '/lib/Listener/DemoContentStateChangedListener.php',
        'template' => $root . '/templates/admin.php',
        'settings' => $root . '/lib/Settings/Admin.php',
        'vendorInterface' => $root . '/vendor/flz-shared/php/src/DemoContent/DemoContentPackInterface.php',
        'vendorEvent' => $root . '/vendor/flz-shared/php/src/Event/DemoContentStateChangedEvent.php',
        'vendorProvisioning' => $root . '/vendor/flz-shared/php/src/Service/DemoAccountProvisioningService.php',
    ];
    $sources = [];
    foreach ($files as $name => $path) {
        $content = @file_get_contents($path);
        assertTrue($content !== false, "Demo-Pack-Datei fehlt: {$name}");
        $sources[$name] = $content;
    }

    $service = $sources['service'];
    foreach ([
        'DemoContentPackInterface',
        "PACK_ID = 'flzrecruitment-demo'",
        'DemoAccountProvisioningService',
        '->provision(self::PACK_ID',
        '->cleanup(self::PACK_ID)',
        'RecruitmentDemoDataService',
        'function packId(',
        'function install(',
        'function cleanup(',
        'function isActive(',
        'function setActive(',
        "'demo_content_active'",
        "flz-demo-recruiting-",
    ] as $contract) {
        assertTrue(str_contains($service, $contract), "DemoPack-Vertrag fehlt: {$contract}");
    }

    foreach (['RecruitmentDemoPackService', '->install()'] as $contract) {
        assertTrue(str_contains($sources['seed'], $contract), "Seed-Command delegiert nicht: {$contract}");
    }
    assertTrue(str_contains($sources['seed'], "setName('flzrecruitment:demo:seed')"));
    foreach (['RecruitmentDemoPackService', '->cleanup()', "setName('flzrecruitment:demo:cleanup')"] as $contract) {
        assertTrue(str_contains($sources['cleanupCommand'], $contract), "Cleanup-Command delegiert nicht: {$contract}");
    }

    foreach (['/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup', "'verb' => 'POST'"] as $contract) {
        assertTrue(str_contains($sources['routes'], $contract), "Demo-Route fehlt: {$contract}");
    }
    foreach ([
        '<command>OCA\\FlzRecruitment\\Command\\SeedDemoCommand</command>',
        '<command>OCA\\FlzRecruitment\\Command\\CleanupDemoCommand</command>',
    ] as $contract) {
        assertTrue(str_contains($sources['info'], $contract), "Command-Registrierung fehlt: {$contract}");
    }
    foreach (['DemoContentStateChangedEvent', 'DemoContentStateChangedListener'] as $contract) {
        assertTrue(str_contains($sources['application'], $contract), "Event-Listener-Registrierung fehlt: {$contract}");
    }
    foreach (['DemoContentStateChangedEvent', 'setActive($event->isActive())'] as $contract) {
        assertTrue(str_contains($sources['listener'], $contract), "Demo-Event-Listener fehlt: {$contract}");
    }

    $controller = $sources['controller'];
    foreach (['private function isAdmin()', '$this->groups->isAdmin(', 'Http::STATUS_FORBIDDEN', 'Http::STATUS_BAD_REQUEST', '$confirmed !== true', 'function install(', 'function cleanup('] as $contract) {
        assertTrue(str_contains($controller, $contract), "Adminschutz fehlt: {$contract}");
    }
    assertTrue(!str_contains($controller, 'NoCSRFRequired'), 'Demo-Routen duerfen CSRF nicht umgehen.');

    foreach (['id="recr-admin-demo-status"', 'id="recr-admin-demo-install"', 'id="recr-admin-demo-cleanup"', 'id="recr-admin-demo-confirm"', 'id="recr-admin-demo-cleanup-confirm"', 'aria-live="polite"'] as $contract) {
        assertTrue(str_contains($sources['template'], $contract), "Demo-Adminoberflaeche fehlt: {$contract}");
    }
    assertTrue(str_contains($sources['settings'], 'demoActive'), 'Admin-Settings reichen den Demo-Status nicht durch.');

    $lock = json_decode((string)file_get_contents($root . '/vendor/flz-shared/flz-shared.lock.json'), true);
    assertTrue(($lock['php_namespace'] ?? '') === 'OCA\\FlzRecruitment\\Vendor\\Filzmann\\Shared', 'Vendor-Bundle-Lock muss den App-Namespace tragen.');
});
