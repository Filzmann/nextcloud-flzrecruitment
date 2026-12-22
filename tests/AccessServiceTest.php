<?php

declare(strict_types=1);

namespace OCP
{
    interface IL10N
    {
        public function t(string $text, array $parameters = []): string;
    }
}

namespace OCA\FlzRecruitment\AppInfo { final class Application { public const APP_ID = 'flzrecruitment'; } }
namespace OCA\FlzRecruitment\Service { final class TemporaryAdminAccessChecker implements \OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker { public function __construct(private bool $active = false) {} public function hasActiveGrant(string $uid): bool { return $this->active; } } }

namespace {
    use OCA\FlzRecruitment\Exception\AccessDeniedException;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshot;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshotService;
    use OCA\FlzRecruitment\Service\RecruitmentAccessService;
    use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
    use OCA\FlzRecruitment\Service\TemporaryAdminAccessChecker;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\IUserManager;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertThrows;
    use function RecruitmentTests\assertTrue;

    final class TestUser implements IUser { public function __construct(private string $uid) {} public function getUID(): string { return $this->uid; } }
    final class TestSession implements IUserSession { public function __construct(private ?IUser $user) {} public function getUser(): ?IUser { return $this->user; } }
    final class TestGroup implements IGroup { public function __construct(private array $members) {} public function inGroup(IUser $user): bool { return in_array($user->getUID(), $this->members, true); } }
    final class TestGroups implements IGroupManager {
        public function __construct(private array $members, private array $admins = []) {}
        public function isAdmin(string $uid): bool { return in_array($uid, $this->admins, true); }
        public function get(string $gid): ?IGroup { return isset($this->members[$gid]) ? new TestGroup($this->members[$gid]) : null; }
    }
    final class TestConfig implements IAppConfig {
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string { return $this->values[$appId][$key] ?? $default; }
        public function setValueString(string $appId, string $key, string $value): void { $this->values[$appId][$key] = $value; }
    }
    final class TestUsers implements IUserManager { public function userExists(string $uid): bool { return true; } }

    final class FixedOrganizationSnapshotService extends OrganizationSnapshotService {
        public function __construct(private OrganizationSnapshot $fixedSnapshot) {}
        public function snapshot(): OrganizationSnapshot { return $this->fixedSnapshot; }
    }

    $organization = static fn(): OrganizationSnapshot => OrganizationSnapshot::valid('1.0', 4, 'test-checksum', [
        'staff_hr' => ['groupId' => 'flz-Stab-HR', 'label' => 'Personalreferat'],
        'finance' => ['groupId' => 'flz-Finanzen', 'label' => 'Finanzen'],
        'payroll' => ['groupId' => 'flz-Lohn', 'label' => 'Lohn'],
        'eb' => ['groupId' => 'flz-EB', 'label' => 'Einsatzbegleitung'],
    ], [
        'west' => ['groupId' => 'flz-Bereich-West', 'label' => 'West'],
    ]);

    $dependencies = static function (string $uid, array $members = [], array $admins = [], bool $activeGrant = false) use ($organization): RecruitmentAccessService {
        $config = new TestConfig();
        $groups = new TestGroups($members, $admins);
        $organizationService = new FixedOrganizationSnapshotService($organization());
        $config->values['flzrecruitment']['permission_settings'] = json_encode([
            'version' => 2,
            'revision' => 1,
            'roleCapabilities' => [
                ...array_fill_keys(\OCA\FlzRecruitment\Service\RecruitmentPermissionPolicy::ACTION_CAPABILITIES, ['staff_hr']),
                \OCA\FlzRecruitment\Service\RecruitmentPermissionPolicy::VIEW_FIRST_GUIDE_DOSSIER => ['eb'],
            ],
            'representatives' => [],
        ], JSON_THROW_ON_ERROR);
        return new RecruitmentAccessService(
            new TestSession(new TestUser($uid)),
            $groups,
            $organizationService,
            new RecruitmentPermissionSettingsService($config, new TestUsers(), $organizationService),
            new TemporaryAdminAccessChecker($activeGrant),
        );
    };

    $previewL10n = new class implements \OCP\IL10N
    {
        public function t(string $text, array $parameters = []): string
        {
            return $text;
        }
    };
    $access = $dependencies('hr-user', ['flz-Stab-HR' => ['hr-user']]);
    $preview = new \OCA\FlzRecruitment\Service\SuiteViewProvider($access, $previewL10n);
    $hr = new TestUser('hr-user');
    $denied = $preview(new TestUser('outside'), true);
    assertSame(false, $denied['visible']);
    assertSame([], $denied['sections']);
    assertSame([], $preview($hr, false)['sections']);
    $tabs = array_column($preview($hr, true)['sections'], 'label');
    assertTrue(in_array('Bewerbungen', $tabs, true) && in_array('Stellen', $tabs, true));
    assertSame('hr-user', $access->currentUid());

    TestRunner::test('anonymous and finance users are denied server-side', static function () use ($dependencies, $organization): void {
        $config = new TestConfig();
        $groups = new TestGroups([]);
        $organizationService = new FixedOrganizationSnapshotService($organization());
        $anonymous = new RecruitmentAccessService(new TestSession(null), $groups, $organizationService, new RecruitmentPermissionSettingsService($config, new TestUsers(), $organizationService), new TemporaryAdminAccessChecker(false));
        assertThrows(static fn () => $anonymous->requireAnyAccess(), AccessDeniedException::class);

        $finance = $dependencies('finance-user', ['flz-Finanzen' => ['finance-user']]);
        assertSame(false, $finance->can(RecruitmentAccessService::VIEW));
    });

    TestRunner::test('HR receives all default action rights while payroll has no implicit role rights', static function () use ($dependencies): void {
        $hr = $dependencies('hr-user', ['flz-Stab-HR' => ['hr-user']]);
        assertTrue($hr->can(RecruitmentAccessService::MANAGE_DELEGATIONS));
        assertTrue($hr->can(RecruitmentAccessService::OVERRIDE_STATUS_TRANSITIONS));
        assertTrue($hr->can(RecruitmentAccessService::INTERVIEW, ['id' => 1, 'status' => 'screening', 'areaKey' => '', 'firstGuideAccess' => false]));

        $payroll = $dependencies('payroll-user', ['flz-Lohn' => ['payroll-user']]);
        $approved = ['id' => 2, 'status' => 'approved_for_hire', 'areaKey' => 'west', 'firstGuideAccess' => true];
        assertSame(false, $payroll->can(RecruitmentAccessService::VIEW_HIRING_DATA, $approved));
        assertSame(false, $payroll->can(RecruitmentAccessService::EDIT_PAYROLL_DATA, $approved));
        assertSame(false, $payroll->can(RecruitmentAccessService::VIEW, $approved));
    });

    TestRunner::test('Nextcloud admins require an active app-local grant', static function () use ($dependencies): void {
        $admin = $dependencies('admin-user', [], ['admin-user']);
        assertSame(false, $admin->can(RecruitmentAccessService::MANAGE_CATALOG));
        assertSame(false, $admin->can(RecruitmentAccessService::MANAGE_DELEGATIONS));
        $admin = $dependencies('admin-user', [], ['admin-user'], true);
        assertTrue($admin->can(RecruitmentAccessService::MANAGE_CATALOG));
        assertTrue($admin->can(RecruitmentAccessService::MANAGE_DELEGATIONS));
        assertTrue($admin->can(RecruitmentAccessService::OVERRIDE_STATUS_TRANSITIONS));
    });

    TestRunner::test('scoped overview keeps ordered workbench statuses', static function () use ($dependencies): void {
        $guide = $dependencies('guide-user', [
            'flz-EB' => ['guide-user'],
            'flz-Bereich-West' => ['guide-user'],
        ]);
        $overview = $guide->filterOverview([
            'jobs' => [['id' => 4]],
            'people' => [['id' => 3]],
            'applications' => [[
                'id' => 2,
                'personId' => 3,
                'jobId' => 4,
                'status' => 'approved_for_hire',
                'areaKey' => 'west',
                'firstGuideAccess' => true,
            ]],
            'templates' => [],
            'applicationStatuses' => ['received', 'screening', 'approved_for_hire'],
        ]);

        assertSame(['received', 'screening', 'approved_for_hire'], $overview['applicationStatuses'] ?? null);
        assertSame([2], array_column($overview['applications'], 'id'));
    });
}
