<?php

declare(strict_types=1);

/**
 * Testet, dass die App ohne Provider-Klassen (flz_organization, orgsuite)
 * keinen Fatal Error reduziert sondern kontrolliert "not available"/leere Rueckgaben liefert.
 *
 * WICHTIG: Dieser Test darf KEINE Stubs für FlzOrganization laden!
 */

/**
 * Autoloader für Test-Stubs, der FlzOrganization explizit NICHT lädt
 */
spl_autoload_register(static function (string $class): void {
    $appRoot = __DIR__ . '/..';
    
    // Lade nur unseren eigenen Namespace und die bereits bekannten Stubs
    foreach ([
        'OCA\\FlzRecruitment\\' => $appRoot . '/lib/',
        'OCA\\FlzDataProtection\\' => $appRoot . '/tests/stubs/FlzDataProtection/',
    ] as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) continue;
        $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require_once $file;
        return;
    }
});

// Manuelle Definition der OCP-Interfaces und Klassen, die wir brauchen
if (!class_exists('OCP\\AppFramework\\App')) {
    eval('namespace OCP\\AppFramework { class App { public function __construct(string $id, array $params = []) {} } }');
}
if (!interface_exists('OCP\\IUser')) {
    eval('namespace OCP { interface IUser { public function getUID(): string; } }');
}
if (!interface_exists('OCP\\IUserSession')) {
    eval('namespace OCP { interface IUserSession { public function getUser(): ?IUser; } }');
}
if (!interface_exists('OCP\\IGroup')) {
    eval('namespace OCP { interface IGroup { public function inGroup(IUser $user): bool; } }');
}
if (!interface_exists('OCP\\IGroupManager')) {
    eval('namespace OCP { interface IGroupManager { public function isAdmin(string $uid): bool; public function get(string $gid): ?IGroup; } }');
}
if (!interface_exists('OCP\\IAppConfig')) {
    eval('namespace OCP { interface IAppConfig { public function getValueString(string $appId, string $key, string $default = \'\'): string; public function setValueString(string $appId, string $key, string $value): void; } }');
}
if (!interface_exists('OCP\\IUserManager')) {
    eval('namespace OCP { interface IUserManager { public function userExists(string $uid): bool; } }');
}
if (!interface_exists('OCP\\App\\IAppManager')) {
    eval('namespace OCP\\App { interface IAppManager { public function getAppInstalledVersions(bool $onlyEnabled): array; public function getEnabledApps(): array; } }');
}
if (!interface_exists('Psr\\Log\\LoggerInterface')) {
    eval('namespace Psr\\Log { interface LoggerInterface { public function warning(string $message, array $context): void; } }');
}
if (!class_exists('OCP\\Server')) {
    eval('namespace OCP { final class Server { public static function get(string $class): ?object { return null; } } }');
}
if (!interface_exists('OCP\\AppFramework\\Bootstrap\\IRegistrationContext')) {
    eval('namespace OCP\\AppFramework\\Bootstrap { interface IRegistrationContext {
    public function registerCapability(string $capability): void; public function registerEventListener(string $eventClass, string $listenerClass): void; public function registerServiceAlias(string $interface, string $implementation): void; } }');
}
if (!interface_exists('OCP\\AppFramework\\Bootstrap\\IBootstrap')) {
    eval('namespace OCP\\AppFramework\\Bootstrap { interface IBootstrap {} }');
}

// Mock-Klassen, die alle required Interfaces implementieren
class MockAppManager implements \OCP\App\IAppManager {
    public function getAppInstalledVersions(bool $onlyEnabled): array {
        return [];
    }
    public function getEnabledApps(): array {
        return [];
    }
}

class MockLogger implements \Psr\Log\LoggerInterface {
    public function warning(string $message, array $context): void {
    }
    public function emergency(string $message, array $context = []): void {}
    public function alert(string $message, array $context = []): void {}
    public function critical(string $message, array $context = []): void {}
    public function error(string $message, array $context = []): void {}
    public function notice(string $message, array $context = []): void {}
    public function info(string $message, array $context = []): void {}
    public function debug(string $message, array $context = []): void {}
    public function log($level, string $message, array $context = []): void {}
}

class MockUser implements \OCP\IUser {
    public function getUID(): string {
        return 'testuser';
    }
}

class MockUserSession implements \OCP\IUserSession {
    public function getUser(): ?\OCP\IUser {
        return new MockUser();
    }
}

class NullUserSession implements \OCP\IUserSession {
    public function getUser(): ?\OCP\IUser {
        return null;
    }
}

class MockGroupManager implements \OCP\IGroupManager {
    public function isAdmin(string $uid): bool {
        return false;
    }
    public function get(string $gid): ?\OCP\IGroup {
        return null;
    }
}

class MockAppConfig implements \OCP\IAppConfig {
    public function getValueString(string $appId, string $key, string $default = ''): string {
        return '';
    }
    public function setValueString(string $appId, string $key, string $value): void {
    }
}

class MockUserManager implements \OCP\IUserManager {
    public function userExists(string $uid): bool {
        return true;
    }
}

use OCA\FlzRecruitment\AppInfo\Application;
use OCA\FlzRecruitment\Organization\OrganizationSnapshot;
use OCA\FlzRecruitment\Organization\OrganizationSnapshotService;
use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
use OCA\FlzRecruitment\Service\JobResponsibilityService;

// Test-Helper-Funktionen definieren
function assertSame(mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new \RuntimeException($message !== '' ? $message : sprintf(
            'Expected %s, got %s',
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

function assertTrue(bool $condition, string $message = 'Expected condition to be true'): void {
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

// Test-Funktion
$test_failures = [];
function run_test(string $name, callable $test): void {
    global $test_failures;
    try {
        $test();
        echo "ok - {$name}\n";
    } catch (\Throwable $error) {
        $test_failures[] = "not ok - {$name}: {$error->getMessage()}";
    }
}

run_test(
    'OrganizationSnapshotService: isContractCompatible returns false when Contract class is missing',
    function (): void {
        // Vorbedingung: FlzOrganization-Klassen sind in der Test-Umgebung NICHT verfügbar
        $isContractClassAvailable = class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\Contract');
        assertSame(false, $isContractClassAvailable, 'FlzOrganization Contract-Klasse sollte in Test-Umgebung NICHT verfügbar sein');

        $appManager = new MockAppManager();
        $logger = new MockLogger();

        $service = new OrganizationSnapshotService($appManager, $logger);

        // Reflektion um geschützte Methode zu testen
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('isContractCompatible');
        $method->setAccessible(true);

        $result = $method->invoke($service);
        assertSame(false, $result, 'isContractCompatible sollte false zurückgeben, wenn Contract-Klasse fehlt');
    }
);

run_test(
    'OrganizationSnapshotService: snapshot returns unavailable when Contract class is missing',
    function (): void {
        // Vorbedingung: FlzOrganization-Klassen sind NICHT verfügbar
        $isContractClassAvailable = class_exists('OCA\\FlzOrganization\\PublicApi\\V1\\Contract');
        assertSame(false, $isContractClassAvailable, 'FlzOrganization Contract-Klasse sollte NICHT verfügbar sein');

        $appManager = new MockAppManager();
        $logger = new MockLogger();

        $service = new OrganizationSnapshotService($appManager, $logger);
        $snapshot = $service->snapshot();

        assertSame(false, $snapshot->isValid(), 'Snapshot sollte ungültig sein, wenn Provider fehlt');
        assertSame(OrganizationSnapshot::MISSING, $snapshot->status(), 'Status sollte MISSING sein');
    }
);

run_test(
    'OrganizationSnapshotService: snapshot returns unavailable with INCOMPATIBLE when flz_organization is installed but classes are missing',
    function (): void {
        // flz_organization ist installiert aber zu alt (Klassen fehlen)
        $appManager = new class extends MockAppManager {
            public function getAppInstalledVersions(bool $onlyEnabled): array {
                return ['flz_organization' => '1.0.0'];
            }
            public function getEnabledApps(): array {
                return ['flz_organization'];
            }
        };
        $logger = new MockLogger();

        $service = new OrganizationSnapshotService($appManager, $logger);
        $snapshot = $service->snapshot();

        // Sollte als INCOMPATIBLE markiert sein, weil die Klassen nicht existieren
        assertSame(false, $snapshot->isValid(), 'Snapshot sollte ungültig sein, wenn Klassen fehlen');
        assertSame(OrganizationSnapshot::INCOMPATIBLE, $snapshot->status(), 'Status sollte INCOMPATIBLE sein');
    }
);

run_test(
    'RecruitmentPermissionSettingsService: defaults works without organization snapshot',
    function (): void {
        $appConfig = new MockAppConfig();
        $userManager = new MockUserManager();

        $appManager = new MockAppManager();
        $logger = new MockLogger();

        $organizationService = new OrganizationSnapshotService($appManager, $logger);
        $settingsService = new RecruitmentPermissionSettingsService($appConfig, $userManager, $organizationService);

        $settings = $settingsService->settings();

        assertSame(true, $settings['valid'], 'Settings sollten gültig sein');
        assertSame(2, $settings['version'], 'Version sollte 2 sein');
        assertSame(0, $settings['revision'], 'Revision sollte 0 sein');
    }
);

run_test(
    'JobResponsibilityService: groups returns empty array when organization is unavailable',
    function (): void {
        $appManager = new MockAppManager();
        $logger = new MockLogger();

        $organizationService = new OrganizationSnapshotService($appManager, $logger);
        $groupManager = new MockGroupManager();

        $service = new JobResponsibilityService($organizationService, $groupManager);

        // Sollte ohne Fatal Error durchlaufen und leeres Array zurückgeben
        $groups = $service->groups('assistance');
        assertSame([], $groups, 'Sollte leeres Array zurückgeben, wenn Organisation nicht verfügbar ist');
    }
);

// Ausgabe aller Failures und Beendigung
if (!empty($test_failures)) {
    fwrite(STDERR, implode("\n", $test_failures) . "\n");
    exit(1);
}

echo "\nAll tests passed!\n";
