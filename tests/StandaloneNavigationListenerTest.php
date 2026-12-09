<?php

declare(strict_types=1);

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
    // Korrekte NC-Schnittstelle: OCP\INavigationManager (NICHT die Variante unter OCP\Navigation)
    if (!interface_exists(INavigationManager::class)) {
        interface INavigationManager { public const TYPE_APPS = 'link'; public function add(callable $entry): void; }
    }
}
namespace OCP\App {
    if (!interface_exists(IAppManager::class)) {
        interface IAppManager { public function isEnabledForUser($appId, $user = null); }
    }
}
namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; }
        }
    }
}

namespace {
    use OCA\FlzRecruitment\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OC\CapabilitiesManager;
    use OCP\IL10N;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
    use OCP\EventDispatcher\Event;

    $l10n = new class implements IL10N {
        public function t(string $text, $parameters = []): string { return $text; }
        public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string { return $count === 1 ? $text_singular : $text_plural; }
        public function l(string $type, $data, array $options = []) { return (string)$data; }
        public function getLanguageCode(): string { return 'de'; }
        public function getLocaleCode(): string { return 'de_DE'; }
    };
    $user = new class implements IUser { public function getUID(): string { return 'navigation-user'; } };
    $session = new class($user) implements IUserSession { public function __construct(private ?IUser $user) {} public function getUser(): ?IUser { return $this->user; } };
    $noSession = new class implements IUserSession { public function getUser(): ?IUser { return null; } };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return '/route/' . $routeName; }
        public function imagePath(string $appName, string $file): string { return '/image/' . $appName . '/' . $file; }
    };

    function createAppManager(bool $orgsuiteEnabled): IAppManager {
        return new class($orgsuiteEnabled) implements IAppManager {
            public function __construct(private bool $enabled) {}
            public function isEnabledForUser($appId, $user = null): bool {
                return $this->enabled && $appId === 'orgsuite';
            }
        };
    }

    function createCapabilitiesManager(array $capabilities, bool $throws = false): CapabilitiesManager {
        return new class($capabilities, $throws) extends CapabilitiesManager {
            public function __construct(private array $capabilities, private bool $throws) {}
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array {
                if ($this->throws) { throw new \RuntimeException('capabilities broken'); }
                return $this->capabilities;
            }
        };
    }

    function createNavigationManager(): INavigationManager {
        return new class implements INavigationManager {
            public array $entries = [];
            public function add(callable $entry): void { $this->entries[] = $entry; }
        };
    }

    function assertNavigationCount(INavigationManager $nav, int $expectedCount, string $testName): void {
        if (count($nav->entries) !== $expectedCount) {
            throw new RuntimeException("$testName: Expected $expectedCount entries, got " . count($nav->entries));
        }
    }

    function assertNavigationEntry(INavigationManager $nav, int $index, array $expected, string $testName): void {
        if (!isset($nav->entries[$index])) {
            throw new RuntimeException("$testName: Entry at index $index not found");
        }
        $entry = ($nav->entries[$index])();
        foreach ($expected as $key => $value) {
            if (($entry[$key] ?? null) !== $value) {
                throw new RuntimeException("$testName: Entry[$key] expected '" . var_export($value, true) . "', got '" . var_export($entry[$key] ?? null, true) . "'");
            }
        }
    }

    /** Exakt bisheriger Navigationseintrag der App (unveraendert: order 84, name Recruitment, route flzrecruitment.page.index). */
    $expectedEntry = [
        'id' => 'flzrecruitment',
        'type' => 'link',
        'app' => 'flzrecruitment',
        'href' => '/route/flzrecruitment.page.index',
        'icon' => '/image/flzrecruitment/app.svg',
        'name' => 'Recruitment',
        'order' => 84,
    ];

    // Fremdes Event wird ignoriert.
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new Event());
    assertNavigationCount($nav, 0, 'Test (0) fremdes Event');

    // Kein eingeloggter Nutzer: keine Navigation.
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($noSession, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (0b) ohne Session');

    // Test (a): orgsuite disabled -> eigener Eintrag (bisheriges Verhalten)
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (a)');
    assertNavigationEntry($nav, 0, $expectedEntry, 'Test (a)');

    // Test (b): orgsuite enabled + menu_enabled=true -> KEIN eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (b)');

    // Test (c): orgsuite enabled + menu_enabled=false -> eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => false]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (c)');
    assertNavigationEntry($nav, 0, $expectedEntry, 'Test (c)');

    // Test (d): orgsuite enabled + Capability-Zugriff wirft -> KEIN eigener Eintrag (defensiver Default)
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager([], throws: true), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (d)');

    // Test (d2): orgsuite enabled + Capability fehlt komplett -> KEIN eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager([]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (d2)');

    // Test (e): orgsuite enabled + menu_enabled=true + menu_apps enthaelt flzrecruitment -> KEIN eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzrecruitment'], 'br' => ['brtop']]]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (e)');

    // Test (f): orgsuite enabled + menu_enabled=true + menu_apps ohne flzrecruitment -> eigener Eintrag (menu_apps-Fallback gegen stilles Verschwinden)
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flzplaner'], 'br' => ['brtop']]]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (f)');
    assertNavigationEntry($nav, 0, $expectedEntry, 'Test (f)');

    // Test (g): orgsuite enabled + menu_enabled=true + menu_apps fehlt (alte OrgSuite) -> KEIN eigener Eintrag (Abwaertskompatibilitaet)
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (g)');

    // Test (h): menu_enabled ist kein bool -> ungueltige Capability, kein eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => 'yes', 'menu_apps' => ['flz' => []]]]), $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (h)');

    // Test (i): null CapabilitiesManager (Fallback-Reader) + orgsuite disabled -> eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(false), $nav, null, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (i)');
    assertNavigationEntry($nav, 0, $expectedEntry, 'Test (i)');

    // Test (j): null CapabilitiesManager (Fallback-Reader) + orgsuite enabled -> kein eigener Eintrag
    $nav = createNavigationManager();
    $listener = new StandaloneNavigationListener($session, createAppManager(true), $nav, null, $url, $l10n);
    $listener->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (j)');

    echo "Filzmann Recruitment standalone navigation test passed\n";
}
