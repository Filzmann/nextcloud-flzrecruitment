<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application { public const APP_ID = 'flzrecruitment'; }
    }
}

namespace OCA\FlzRecruitment\Service {
    if (!class_exists(RecruitmentDemoDataService::class, false)) {
        /** Test-Double: zeichnet nur Aufrufe auf, damit das Pack gegen die echten Provisioning-Regeln geprüft wird. */
        final class RecruitmentDemoDataService {
            public int $installCalls = 0;
            public int $cleanupCalls = 0;
            public function install(): array {
                $this->installCalls++;
                return ['jobs' => 2, 'people' => 4, 'applications' => 4, 'basisQualifications' => 1, 'templates' => 2];
            }
            public function cleanup(): array {
                $this->cleanupCalls++;
                return ['jobs' => 2, 'people' => 4, 'applications' => 4, 'basisQualifications' => 1, 'templates' => 2, 'interviews' => 1];
            }
        }
    }
}

namespace {

    use OCA\FlzRecruitment\Service\RecruitmentDemoDataService;
    use OCA\FlzRecruitment\Service\RecruitmentDemoPackService;
    use OCA\FlzRecruitment\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\FlzRecruitment\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertTrue;

    final class PackFakeUser implements IUser {
        public bool $deleted = false;
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): string { return 'Database'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return $password !== ''; }
        public function setDisplayName(string $displayName): void {}
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class PackFakeUserManager implements IUserManager {
        /** @var array<string,PackFakeUser> */
        public array $users = [];
        public function userExists(string $uid): bool { return $this->get($uid) !== null; }
        public function get(string $userId): ?IUser {
            $user = $this->users[$userId] ?? null;
            return $user?->deleted ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            return $this->users[$uid] = new PackFakeUser($uid);
        }
    }

    final class PackFakeGroup implements IGroup {
        /** @var list<string> */
        public array $members = [];
        public bool $deleted = false;
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return true; }
        public function addUser(IUser $user): void { $this->members[] = $user->getUID(); }
        public function removeUser(IUser $user): void {
            $this->members = array_values(array_filter($this->members, static fn(string $uid): bool => $uid !== $user->getUID()));
        }
        public function inGroup(IUser $user): bool { return in_array($user->getUID(), $this->members, true); }
        public function getUsers(): array { return array_map(static fn(string $uid): IUser => new PackFakeUser($uid), $this->members); }
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class PackFakeGroupManager implements IGroupManager {
        /** @var array<string,PackFakeGroup> */
        public array $groups = [];
        public function isAdmin(string $uid): bool { return false; }
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return $group?->deleted ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            return $this->groups[$gid] = new PackFakeGroup($gid);
        }
    }

    final class PackFakeConfig implements IAppConfig {
        /** @var array<string,array<string,mixed>> */
        public array $values = [];
        public function getValueString(string $app, string $key, string $default = ''): string {
            return (string)($this->values[$app][$key] ?? $default);
        }
        public function setValueString(string $app, string $key, string $value): void { $this->values[$app][$key] = $value; }
        public function deleteKey(string $app, string $key): void { unset($this->values[$app][$key]); }
        public function getValueBool(string $app, string $key, bool $default = false): bool {
            return (bool)($this->values[$app][$key] ?? $default);
        }
        public function setValueBool(string $app, string $key, bool $value): void { $this->values[$app][$key] = $value; }
    }

    function packFixture(): array {
        $users = new PackFakeUserManager();
        $groups = new PackFakeGroupManager();
        $config = new PackFakeConfig();
        $accounts = new DemoAccountProvisioningService($users, $groups, $config);
        $demoData = new RecruitmentDemoDataService();
        $pack = new RecruitmentDemoPackService($accounts, $demoData, $config);
        return [$pack, $accounts, $demoData, $users, $groups, $config];
    }

    TestRunner::test('pack implements the shared contract and installs synthetic data plus one demo account', static function (): void {
        [$pack, $accounts, $demoData, $users, $groups, $config] = packFixture();
        assertTrue($pack instanceof DemoContentPackInterface);
        assertSame('flzrecruitment-demo', $pack->packId());
        assertTrue(!$pack->isActive(), 'Vor der Installation darf der Pack nicht aktiv sein.');

        $result = $pack->install();
        assertSame(1, $result['accounts']['createdUsers']);
        assertSame(0, $result['accounts']['createdGroups'], 'Gruppen werden nicht mehr automatisch angelegt.');
        assertSame(['Stab-HR'], $result['accounts']['proposedGroups'] ?? [], 'Die reale Rollengruppe muss als Neuanlage-Vorschlag gemeldet werden.');
        assertSame(1, $demoData->installCalls);
        assertSame(2, $result['jobs']);
        assertTrue($pack->isActive(), 'install() muss den app-eigenen Status aktiv setzen.');
        assertTrue($users->userExists('flz-demo-recruiting-hr'), 'Das Demo-Recruiting-Konto fehlt.');
        assertTrue(!isset($groups->groups['Stab-HR']), 'Die Gruppe darf nicht automatisch angelegt werden.');
    });

    TestRunner::test('install is idempotent and reuses the registered demo account', static function (): void {
        [$pack, $accounts, $demoData, $users, $groups] = packFixture();
        $pack->install();
        $second = $pack->install();
        assertSame(0, $second['accounts']['createdUsers']);
        assertSame(1, $second['accounts']['reusedUsers']);
        assertSame(0, $second['accounts']['createdGroups']);
        assertSame(2, $demoData->installCalls, 'Auch die Datenebene muss wiederholbar bleiben.');
        assertSame(0, count($groups->groups), 'Es darf keine Gruppe automatisch angelegt werden.');
    });

    TestRunner::test('cleanup removes app demo data, demo account and demo group and is idempotent', static function (): void {
        [$pack, $accounts, $demoData, $users, $groups, $config] = packFixture();
        $pack->install();
        $result = $pack->cleanup();
        assertSame(1, $demoData->cleanupCalls);
        assertSame(1, $result['deletedUsers']);
        assertSame(0, $result['deletedGroups'], 'Nie angelegte Gruppen werden nicht gelöscht.');
        assertSame([], $result['keptGroups']);
        assertSame(2, $result['jobs']);
        assertTrue(!$pack->isActive(), 'cleanup() muss den app-eigenen Status deaktivieren.');
        assertTrue(!$users->userExists('flz-demo-recruiting-hr'));
        assertTrue($groups->get('Stab-HR') === null);

        $again = $pack->cleanup();
        assertSame(0, $again['deletedUsers']);
        assertSame(0, $again['deletedGroups']);
        assertSame(2, $demoData->cleanupCalls, 'cleanup() muss idempotent erneut laufen duerfen.');
        assertTrue(!$pack->isActive());
    });

    TestRunner::test('cleanup never touches foreign accounts or groups', static function (): void {
        [$pack, $accounts, $demoData, $users, $groups, $config] = packFixture();
        $foreign = new PackFakeUser('foreign-user');
        $users->users['foreign-user'] = $foreign;
        $foreignGroup = new PackFakeGroup('foreign-group');
        $foreignGroup->members[] = 'foreign-user';
        $groups->groups['foreign-group'] = $foreignGroup;

        $pack->install();
        $pack->cleanup();

        assertTrue(!$foreign->deleted, 'Fremdkonten duerfen nicht geloescht werden.');
        assertTrue($users->userExists('foreign-user'));
        assertTrue(!$foreignGroup->deleted, 'Fremdgruppen duerfen nicht geloescht werden.');
        assertSame(['foreign-user'], $foreignGroup->members);
    });

    TestRunner::test('provisioning refuses an existing account that is not a registered demo account', static function (): void {
        [$pack, $accounts, $demoData, $users, $groups, $config] = packFixture();
        $users->users['someone-else'] = new PackFakeUser('someone-else');
        $thrown = null;
        try {
            $accounts->provision('flzrecruitment-demo', [
                ['uid' => 'someone-else', 'displayName' => 'Fremdkonto', 'groups' => ['Stab-HR']],
            ]);
        } catch (\RuntimeException $error) {
            $thrown = $error;
        }
        assertTrue($thrown !== null, 'Ein nicht registriertes Fremdkonto muss abgewiesen werden.');
        assertTrue(!isset($groups->groups['Stab-HR']), 'Das Preflight muss vor jeder Mutation abbrechen.');
        assertTrue(!$users->users['someone-else']->deleted);
    });
}
