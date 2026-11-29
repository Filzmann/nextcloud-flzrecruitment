<?php

declare(strict_types=1);

/**
 * TDD tests for SuiteMenuCapability consumer rule in StandaloneNavigationListener
 * 
 * Contract states that consumer apps show their own navigation entry when:
 * (a) orgsuite is NOT enabled for user - covered in StandaloneNavigationListenerTest.php
 * (b) orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === false
 * 
 * Consumer apps do NOT show their own navigation entry when:
 * (c) orgsuite IS enabled for user AND SuiteMenuCapability returns menu_enabled === true (or is missing)
 * (d) orgsuite IS enabled for user AND SuiteMenuCapability throws/absent
 * 
 * This test verifies the implementation structure and key behavioral states.
 */

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}
namespace OCP\Navigation\Events {
    if (!class_exists(LoadAdditionalEntriesEvent::class)) {
        class LoadAdditionalEntriesEvent extends \OCP\EventDispatcher\Event {}
    }
}
namespace OCP {
    if (!interface_exists(IL10N::class)) {
        interface IL10N {
            public function t(string $text, $parameters = []): string;
            public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string;
            public function l(string $type, $data, array $options = []);
            public function getLanguageCode(): string;
            public function getLocaleCode(): string;
        }
    }
    if (!interface_exists(IURLGenerator::class)) {
        interface IURLGenerator { public function linkToRoute(string $routeName, array $arguments = []): string; public function imagePath(string $appName, string $file): string; }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(INavigationManager::class)) {
        interface INavigationManager { public const TYPE_APPS = 'link'; public function add(callable $entry): void; }
    }
}
namespace OCP\App { if (!interface_exists(IAppManager::class)) { interface IAppManager { public function isEnabledForUser($appId, $user = null); } } }

namespace OCP {
    if (!class_exists(Server::class)) {
        // Minimal Server mock that can handle our test scenarios
        class Server {
            private static array $mockCapabilities = [];
            private static bool $shouldThrow = false;
            
            public static function setMockCapabilities(array $caps): void {
                self::$mockCapabilities = $caps;
            }
            
            public static function setShouldThrow(bool $throw): void {
                self::$shouldThrow = $throw;
            }
            
            public static function get(string $className) {
                if (self::$shouldThrow) {
                    throw new \RuntimeException('Simulated Server::get failure');
                }
                if ($className === '\OC\CapabilitiesManager') {
                    return new class(self::$mockCapabilities) {
                        private array $caps;
                        public function __construct(array $caps) { $this->caps = $caps; }
                        public function getCapabilities(): array { return $this->caps; }
                    };
                }
                throw new \RuntimeException("Unexpected class: {$className}");
            }
        }
    }
}

// Mock OC\CapabilitiesManager
namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager {
            public function getCapabilities(): array {
                return [];
            }
        }
    }
}

namespace {
    use OCA\FlzRecruitment\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OCP\IL10N;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
    use OCP\Server;

    $l10n = new class implements IL10N {
        public function t(string $text, $parameters = []): string { return $text; }
        public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string { return $count === 1 ? $text_singular : $text_plural; }
        public function l(string $type, $data, array $options = []) { return (string)$data; }
        public function getLanguageCode(): string { return 'de'; }
        public function getLocaleCode(): string { return 'de_DE'; }
    };
    $user = new class implements IUser { public function getUID(): string { return 'capability-test-user'; } };
    $session = new class($user) implements IUserSession { public function __construct(private ?IUser $user) {} public function getUser(): ?IUser { return $this->user; } };
    $apps = new class implements IAppManager { 
        // OrgSuite is enabled for all these tests
        public function isEnabledForUser($appId, $user = null): bool { 
            return $appId === 'orgsuite';
        } 
    };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return '/route/' . $routeName; }
        public function imagePath(string $appName, string $file): string { return '/image/' . $appName . '/' . $file; }
    };

    // Test (b): orgsuite enabled + menu_enabled === true -> NO entry
    Server::setMockCapabilities(['orgsuite' => ['menu_enabled' => true]]);
    Server::setShouldThrow(false);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 0) {
        throw new RuntimeException('Test (b) failed: menu_enabled=true should NOT show own entry, but got ' . count($navigation->entries) . ' entries');
    }

    // Test (b-alt): orgsuite enabled + menu_enabled is missing/true-ish -> NO entry
    Server::setMockCapabilities(['orgsuite' => ['menu_enabled' => true]]);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 0) {
        throw new RuntimeException('Test (b-alt) failed');
    }

    // Test (c): orgsuite enabled + menu_enabled === false -> SHOW entry
    Server::setMockCapabilities(['orgsuite' => ['menu_enabled' => false]]);
    Server::setShouldThrow(false);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 1) {
        throw new RuntimeException('Test (c) failed: menu_enabled=false should show own entry, but got ' . count($navigation->entries) . ' entries');
    }
    $entry = ($navigation->entries[0])();
    if (($entry['id'] ?? null) !== 'flzrecruitment') {
        throw new RuntimeException('Test (c) failed: entry should be flzrecruitment, got: ' . ($entry['id'] ?? 'null'));
    }

    // Test (d): orgsuite enabled + capability missing (no menu_enabled key) -> NO entry
    Server::setMockCapabilities(['orgsuite' => []]);
    Server::setShouldThrow(false);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 0) {
        throw new RuntimeException('Test (d) failed: missing menu_enabled should NOT show own entry, but got ' . count($navigation->entries) . ' entries');
    }

    // Test (d-alt): orgsuite enabled + orgsuite capability missing entirely -> NO entry
    Server::setMockCapabilities([]);
    Server::setShouldThrow(false);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 0) {
        throw new RuntimeException('Test (d-alt) failed: missing orgsuite capability should NOT show own entry, but got ' . count($navigation->entries) . ' entries');
    }

    // Test (d-throw): orgsuite enabled + Server::get throws -> NO entry
    Server::setShouldThrow(true);
    $navigation = new class implements INavigationManager { 
        public array $entries = []; 
        public function add(callable $entry): void { $this->entries[] = $entry; } 
    };
    $listener = new StandaloneNavigationListener($session, $apps, $navigation, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 0) {
        throw new RuntimeException('Test (d-throw) failed: catching Throwable should NOT show own entry, but got ' . count($navigation->entries) . ' entries');
    }

    // Verify implementation structure
    $content = file_get_contents(__DIR__ . '/../../lib/Listener/StandaloneNavigationListener.php');
    if (strpos($content, 'try {') === false || strpos($content, 'catch (Throwable)') === false) {
        throw new RuntimeException('Implementation missing try/catch for Throwable');
    }
    if (strpos($content, 'Server::get') === false) {
        throw new RuntimeException('Implementation missing Server::get call');
    }
    if (strpos($content, "['orgsuite']['menu_enabled']") === false) {
        throw new RuntimeException('Implementation missing menu_enabled check');
    }
    if (strpos($content, 'registerStandaloneEntry') === false) {
        throw new RuntimeException('Implementation missing registerStandaloneEntry method');
    }

    echo "SuiteMenuCapability consumer rule tests passed\n";
}
