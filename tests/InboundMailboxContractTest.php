<?php

declare(strict_types=1);

namespace {
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertTrue;

    TestRunner::test('inbound mailbox routes are registered for the admin controller', static function (): void {
        $root = dirname(__DIR__);
        $routes = file_get_contents($root . '/appinfo/routes.php');
        assertTrue($routes !== false);
        foreach ([
            "'inbound_mailbox_admin#listMailboxes'",
            "'inbound_mailbox_admin#createMailbox'",
            "'inbound_mailbox_admin#updateMailbox'",
            "'inbound_mailbox_admin#deleteMailbox'",
            "'inbound_mailbox_admin#testMailbox'",
            "'inbound_mailbox_admin#fetchMailbox'",
            "'inbound_mailbox_admin#defaults'",
            "'inbound_mailbox_admin#saveDefaults'",
            "'/api/admin/inbound-mailboxes'",
            "'/api/admin/inbound-mailbox-defaults'",
        ] as $needle) {
            assertTrue(str_contains($routes, $needle), "Route fehlt: {$needle}");
        }
    });

    TestRunner::test('inbound mailbox write routes stay CSRF-protected and admin-checked', static function (): void {
        $source = file_get_contents(dirname(__DIR__) . '/lib/Controller/InboundMailboxAdminController.php');
        assertTrue($source !== false);
        assertTrue(!str_contains($source, 'NoCSRFRequired'), 'Schreibende Postfachrouten dürfen CSRF nicht deaktivieren.');
        assertTrue(substr_count($source, '#[NoAdminRequired]') >= 8, 'Jede Postfachroute braucht NoAdminRequired mit serverseitiger Adminprüfung.');
        assertTrue(substr_count($source, 'requireAdmin()') >= 9, 'Jede Postfachaktion muss isNextcloudAdmin() serverseitig prüfen.');
        assertTrue(str_contains($source, 'isNextcloudAdmin()'), 'Die native Adminprüfung fehlt.');
    });

    TestRunner::test('fetch job is registered in info.xml and by an idempotent migration', static function (): void {
        $root = dirname(__DIR__);
        $info = file_get_contents($root . '/appinfo/info.xml');
        assertTrue($info !== false && str_contains($info, 'OCA\\FlzRecruitment\\BackgroundJob\\InboundMailboxFetchJob'), 'Der Abrufjob fehlt in info.xml.');
        $migration = file_get_contents($root . '/lib/Migration/Version000018Date20261130001.php');
        assertTrue($migration !== false, 'Die Job-Registrierungsmigration fehlt.');
        assertTrue(str_contains($migration, 'IJobList'), 'Die Migration nutzt nicht die öffentliche JobList.');
        assertTrue(str_contains($migration, 'InboundMailboxFetchJob::class'), 'Die Migration registriert den falschen Job.');
        assertTrue(str_contains($migration, '->has(') && str_contains($migration, '->add('), 'Die Migration ist nicht idempotent guarded.');
    });

    TestRunner::test('the imap adapter is the registered implementation of the public adapter contract', static function (): void {
        $root = dirname(__DIR__);
        $app = file_get_contents($root . '/lib/AppInfo/Application.php');
        assertTrue($app !== false);
        assertTrue(str_contains($app, 'registerServiceAlias(InboundMailboxAdapter::class, ImapInboundMailboxAdapter::class)'), 'DI-Alias für den Empfangsadapter fehlt.');
        $contract = file_get_contents($root . '/lib/Contract/InboundMailboxAdapter.php');
        assertTrue($contract !== false && str_contains($contract, 'interface InboundMailboxAdapter'), 'Der Adaptervertrag fehlt.');
        assertTrue(str_contains($contract, 'öffentliche Protokollschnittstellen'), 'Der Vertrag muss auf öffentliche Protokollschnittstellen beschränkt bleiben.');
    });

    TestRunner::test('the admin settings surface exposes the inbound mailbox section', static function (): void {
        $root = dirname(__DIR__);
        $admin = file_get_contents($root . '/lib/Settings/Admin.php');
        $template = file_get_contents($root . '/templates/admin.php');
        assertTrue($admin !== false && str_contains($admin, 'InboundMailboxSettingsService'), 'Settings/Admin injiziert den Postfachservice nicht.');
        assertTrue($admin !== false && str_contains($admin, 'inboundMailboxes'), 'Settings/Admin übergibt die Postfachliste nicht an das Template.');
        assertTrue($template !== false && str_contains($template, 'recr-admin-inbound-form'), 'Das Postfachformular fehlt im Admin-Template.');
        assertTrue($template !== false && str_contains($template, 'recr-admin-inbound-defaults-form'), 'Das Kopano-Vorgabeformular fehlt im Admin-Template.');
        assertTrue($template !== false && !preg_match('/password[^>]*value=/i', $template), 'Das Admin-Template darf kein Passwort vorausfüllen.');
    });
}
