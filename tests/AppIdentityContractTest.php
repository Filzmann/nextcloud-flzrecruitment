<?php

declare(strict_types=1);

use RecruitmentTests\TestRunner;

use function RecruitmentTests\assertTrue;

TestRunner::test('technical app identity is consistently flzrecruitment', static function (): void {
    $root = dirname(__DIR__);
    $info = file_get_contents($root . '/appinfo/info.xml');
    $application = file_get_contents($root . '/lib/AppInfo/Application.php');
    $listener = @file_get_contents($root . '/lib/Listener/StandaloneNavigationListener.php');
    $template = file_get_contents($root . '/templates/index.php');
    $api = file_get_contents($root . '/js/modules/api.js');
    $access = file_get_contents($root . '/lib/Service/RecruitmentAccessService.php');
    $organizationAdapter = file_get_contents($root . '/lib/Organization/OrganizationSnapshotService.php');

    foreach ([
        'appinfo/info.xml' => $info,
        'lib/AppInfo/Application.php' => $application,
        'lib/Listener/StandaloneNavigationListener.php' => $listener,
        'templates/index.php' => $template,
        'js/modules/api.js' => $api,
        'lib/Service/RecruitmentAccessService.php' => $access,
        'lib/Organization/OrganizationSnapshotService.php' => $organizationAdapter,
    ] as $path => $source) {
        assertTrue($source !== false, "Identity contract source is missing: {$path}");
    }

    assertTrue(str_contains($info, '<id>flzrecruitment</id>'), 'Nextcloud app ID is not flzrecruitment');
    assertTrue(str_contains($info, '<name>Filzmann Recruitment</name>'), 'Display name is not Filzmann Recruitment');
    assertTrue(!str_contains($info, '<navigations>'), 'Static navigation would bypass the standalone/suite contract');
    assertTrue(str_contains($application, "public const APP_ID = 'flzrecruitment';"), 'Bootstrap app ID is not flzrecruitment');
    assertTrue(str_contains($application, 'LoadAdditionalEntriesEvent::class'), 'Standalone navigation listener is not registered');
    assertTrue(str_contains($listener, "linkToRoute('flzrecruitment.page.index')"), 'Standalone navigation is not app-local');
    assertTrue(!str_contains($listener, 'LocalBase'), 'Standalone navigation must not consume LocalBase');
    assertTrue(str_contains($template, "Util::addStyle('flzrecruitment', 'style');"), 'Template assets use the old app ID');
    assertTrue(str_contains($api, "appId: 'flzrecruitment'"), 'API client uses the old app route');
    assertTrue(str_contains($template, "addScript('flzrecruitment', 'shared/api-client');"), 'The shared api-client bundle is not registered in the template');
    $apiClientPos = strpos($template, "addScript('flzrecruitment', 'shared/api-client');");
    $apiModulePos = strpos($template, "addScript('flzrecruitment', 'modules/api');");
    assertTrue($apiClientPos !== false && $apiModulePos !== false && $apiClientPos < $apiModulePos, 'The shared api-client must be loaded before modules/api');
    assertTrue(str_contains($access, 'OrganizationSnapshotService'), 'Access does not consume the app-local Organization V1 adapter');
    assertTrue(str_contains($organizationAdapter, 'OCA\\FlzOrganization\\PublicApi\\V1'), 'Organization adapter bypasses the public flz_organization V1 boundary');
    assertTrue(!str_contains($organizationAdapter, 'OCA\\LocalBase'), 'Organization adapter retains a second LocalBase source');
    assertTrue(!str_contains($access, 'OCA\\LocalBase\\Organization'), 'Access still consumes internal LocalBase organization classes');
    assertTrue(!str_contains($access, "'flzrecruitment-admin'"), 'Access still maintains a parallel app-specific role hierarchy');
});
