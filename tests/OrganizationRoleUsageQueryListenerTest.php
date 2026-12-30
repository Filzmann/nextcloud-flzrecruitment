<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
        interface IAppConfig {
            public function getValueString(string $appId, string $key, string $default = ''): string;
            public function setValueString(string $appId, string $key, string $value): void;
        }
    }
    if (!interface_exists(IUserManager::class)) {
        interface IUserManager { public function userExists(string $uid): bool; }
    }
}

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application { public const APP_ID = 'flzrecruitment'; }
    }
}

namespace {
    use OCA\FlzRecruitment\Listener\OrganizationRoleUsageQueryListener;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshot;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshotService;
    use OCA\FlzRecruitment\Service\RecruitmentPermissionPolicy;
    use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
    use OCA\FlzOrganization\PublicApi\V1\OrganizationRoleUsageQueryEvent;
    use OCP\EventDispatcher\Event;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertTrue;

    final class RoleUsageOrganizationService extends OrganizationSnapshotService {
        public function __construct(private OrganizationSnapshot $fixedSnapshot) {}
        public function snapshot(): OrganizationSnapshot { return $this->fixedSnapshot; }
    }

    $config = new class implements \OCP\IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string { return $this->values[$appId][$key] ?? $default; }
        public function setValueString(string $appId, string $key, string $value): void { $this->values[$appId][$key] = $value; }
    };
    $users = new class implements \OCP\IUserManager {
        public function userExists(string $uid): bool { return true; }
    };
    $organization = new RoleUsageOrganizationService(OrganizationSnapshot::valid('1.0', 1, 'test-checksum', [
        'staff_hr' => ['groupId' => 'group-hr', 'label' => 'Personalreferat'],
        'eb' => ['groupId' => 'group-eb', 'label' => 'Einsatzbegleitung'],
    ], []));

    TestRunner::test('Listener: Default-Berechtigungsmatrix plus Berufsgruppen-Rollenschlüssel werden gemeldet', static function () use ($config, $users, $organization): void {
        $listener = new OrganizationRoleUsageQueryListener(new RecruitmentPermissionSettingsService($config, $users, $organization));
        $event = new OrganizationRoleUsageQueryEvent();
        $listener->handle($event);
        assertSame(
            ['bl', 'care_office', 'deputy_bl', 'deputy_pdl', 'eb', 'finance_lead', 'gf_as', 'gf_digi', 'office', 'pdl', 'pfk', 'secretariat', 'staff_hr'],
            array_keys($event->usedRoleKeys()),
            'Vereinigung aus Default-Matrix (staff_hr, eb) und Berufsgruppen-Schlüsseln muss vollständig gemeldet werden',
        );
        assertSame(['flzrecruitment'], $event->usedBy('staff_hr'), 'Provider-App-ID muss flzrecruitment sein');
    });

    TestRunner::test('Listener: persistierte Berechtigungsmatrix wird gemeldet', static function () use ($config, $users, $organization): void {
        $roleCapabilities = [];
        foreach (RecruitmentPermissionPolicy::ROLE_ASSIGNABLE_CAPABILITIES as $capability) {
            $roleCapabilities[$capability] = ['custom_role'];
        }
        $roleCapabilities[RecruitmentPermissionPolicy::VIEW_FIRST_GUIDE_DOSSIER] = ['eb'];
        $roleCapabilities[RecruitmentPermissionPolicy::MANAGE_DELEGATIONS] = ['staff_hr'];
        $config->setValueString('flzrecruitment', 'permission_settings', json_encode([
            'version' => 2,
            'revision' => 1,
            'valid' => true,
            'roleCapabilities' => $roleCapabilities,
            'representatives' => [],
        ], JSON_THROW_ON_ERROR));
        $listener = new OrganizationRoleUsageQueryListener(new RecruitmentPermissionSettingsService($config, $users, $organization));
        $event = new OrganizationRoleUsageQueryEvent();
        $listener->handle($event);
        $used = $event->usedRoleKeys();
        assertTrue(isset($used['custom_role']), 'Der persistierte Rollenschlüssel custom_role muss gemeldet werden');
        assertTrue(isset($used['pdl']), 'Die Berufsgruppen-Schlüssel müssen weiterhin gemeldet werden');
        assertSame(['flzrecruitment'], $used['custom_role']);
    });

    TestRunner::test('Listener: fremde Events werden ignoriert', static function () use ($config, $users, $organization): void {
        $listener = new OrganizationRoleUsageQueryListener(new RecruitmentPermissionSettingsService($config, $users, $organization));
        $listener->handle(new Event());
        assertTrue(true, 'fremdes Event darf keine Ausnahme werfen');
    });
}
