<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace OCA\FlzPermissionMatrix\PublicApi\V1 {
    if (!interface_exists(PermissionChangeHandler::class)) {
        interface PermissionChangeHandler {
            public function descriptor(): PermissionChangeHandlerDescriptor;
            public function supports(string $objectType, string $object, string $appId): bool;
            public function grant(string $object, string $appId, string $group): array;
            public function revoke(string $object, string $appId, string $group): array;
        }
    }
    if (!interface_exists(DetailedPermissionChangeHandler::class)) {
        interface DetailedPermissionChangeHandler extends PermissionChangeHandler {
            public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool;
            public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
            public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
        }
    }
    if (!class_exists(PermissionChangeHandlerDescriptor::class)) {
        final class PermissionChangeHandlerDescriptor {
            public function __construct(private string $appId, private string $displayName, private string $contractVersion, private array $capabilities) {}
            public function appId(): string { return $this->appId; }
            public function capabilities(): array { return $this->capabilities; }
        }
    }
    if (!class_exists(RegisterPermissionChangeHandlersEvent::class)) {
        final class RegisterPermissionChangeHandlersEvent extends \OCP\EventDispatcher\Event {
            /** @var array<string, PermissionChangeHandler> */
            public array $registered = [];
            public function register(PermissionChangeHandler $handler): void { $this->registered[$handler->descriptor()->appId()] = $handler; }
            public function handlers(): array { return $this->registered; }
        }
    }
}

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application { public const APP_ID = 'flzrecruitment'; }
    }
}

namespace {
    use OCA\FlzRecruitment\Exception\ValidationException;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshot;
    use OCA\FlzRecruitment\Organization\OrganizationSnapshotService;
    use OCA\FlzRecruitment\Permission\RecruitmentPermissionChangeHandler;
    use OCA\FlzRecruitment\Permission\RecruitmentPermissionChangeHandlerListener;
    use OCA\FlzRecruitment\Service\RecruitmentPermissionPolicy;
    use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertThrows;
    use function RecruitmentTests\assertTrue;

    final class HandlerOrganizationService extends OrganizationSnapshotService {
        public function __construct(private OrganizationSnapshot $fixedSnapshot) {}
        public function snapshot(): OrganizationSnapshot { return $this->fixedSnapshot; }
    }

    $makeConfig = static function (): object {
        return new class implements \OCP\IAppConfig {
            public array $values = [];
            public function getValueString(string $appId, string $key, string $default = ''): string { return $this->values[$appId][$key] ?? $default; }
            public function setValueString(string $appId, string $key, string $value): void { $this->values[$appId][$key] = $value; }
        };
    };
    $makeUsers = static function (): object {
        return new class implements \OCP\IUserManager {
            public function userExists(string $uid): bool { return true; }
        };
    };
    $makeSnapshot = static fn (): OrganizationSnapshot => OrganizationSnapshot::valid('1.0', 4, 'test-checksum', [
        'staff_hr' => ['groupId' => 'group-hr', 'label' => 'Personalreferat'],
        'eb' => ['groupId' => 'group-eb', 'label' => 'Einsatzbegleitung'],
        'payroll' => ['groupId' => 'group-payroll', 'label' => 'Lohnbuchhaltung'],
    ], []);

    TestRunner::test('descriptor and supports identify only own app rows', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($makeConfig(), $makeUsers(), new HandlerOrganizationService($makeSnapshot())));

        assertSame('flzrecruitment', $handler->descriptor()->appId());
        assertSame(['right-change'], $handler->descriptor()->capabilities());
        assertTrue($handler->supports('Bewerbung', 'Akte', 'flzrecruitment'));
        assertTrue(!$handler->supports('Bewerbung', 'Akte', 'brstunden'));
        assertTrue($handler->supportsDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment'));
        assertTrue(!$handler->supportsDetailed('Bewerbung', 'Akte', 'unbekannt', 'flzrecruitment'));
        assertTrue(!$handler->supportsDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'brstunden'));
    });

    TestRunner::test('base grant and revoke without permission key throw DomainException', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($makeConfig(), $makeUsers(), new HandlerOrganizationService($makeSnapshot())));

        assertThrows(static fn () => $handler->grant('Akte', 'flzrecruitment', 'group-eb'), \DomainException::class);
        assertThrows(static fn () => $handler->revoke('Akte', 'flzrecruitment', 'group-eb'), \DomainException::class);
    });

    TestRunner::test('grantDetailed maps the group to its organization role and persists only roleCapabilities', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $config = $makeConfig();
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($config, $makeUsers(), new HandlerOrganizationService($makeSnapshot())));

        $result = $handler->grantDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment', 'group-eb');

        assertSame('["staff_hr"]', $result['before']);
        assertSame('["staff_hr","eb"]', $result['after']);
        $stored = json_decode($config->values['flzrecruitment']['permission_settings'], true);
        assertSame(['staff_hr', 'eb'], $stored['roleCapabilities'][RecruitmentPermissionPolicy::VIEW_DOSSIER]);
        assertSame(2, $stored['version']);
    });

    TestRunner::test('revokeDetailed removes the mapped role again', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $config = $makeConfig();
        $service = new RecruitmentPermissionSettingsService($config, $makeUsers(), new HandlerOrganizationService($makeSnapshot()));
        $handler = new RecruitmentPermissionChangeHandler($service);

        $handler->grantDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment', 'group-eb');
        $result = $handler->revokeDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment', 'group-eb');

        assertSame('["staff_hr","eb"]', $result['before']);
        assertSame('["staff_hr"]', $result['after']);
        $stored = json_decode($config->values['flzrecruitment']['permission_settings'], true);
        assertSame(['staff_hr'], $stored['roleCapabilities'][RecruitmentPermissionPolicy::VIEW_DOSSIER]);
    });

    TestRunner::test('unknown permission or group is rejected without writing', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $config = $makeConfig();
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($config, $makeUsers(), new HandlerOrganizationService($makeSnapshot())));

        assertThrows(static fn () => $handler->grantDetailed('Bewerbung', 'Akte', 'unbekannt', 'flzrecruitment', 'group-eb'), \InvalidArgumentException::class);
        assertThrows(static fn () => $handler->grantDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment', 'unzugeordnet'), \InvalidArgumentException::class);
        assertTrue(!isset($config->values['flzrecruitment']), 'AppConfig darf nicht beschrieben worden sein');
    });

    TestRunner::test('unavailable organization snapshot is rejected without writing', static function () use ($makeConfig, $makeUsers): void {
        $config = $makeConfig();
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService(
            $config,
            $makeUsers(),
            new HandlerOrganizationService(OrganizationSnapshot::unavailable(OrganizationSnapshot::UNAVAILABLE)),
        ));

        assertThrows(static fn () => $handler->grantDetailed('Bewerbung', 'Akte', RecruitmentPermissionPolicy::VIEW_DOSSIER, 'flzrecruitment', 'group-eb'), \InvalidArgumentException::class);
        assertTrue(!isset($config->values['flzrecruitment']), 'AppConfig darf nicht beschrieben worden sein');
    });

    TestRunner::test('role-restricted capability stays server-side enforced', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $config = $makeConfig();
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($config, $makeUsers(), new HandlerOrganizationService($makeSnapshot())));

        // Vertretungsfreigaben duerfen nur dem Personalreferat zugeordnet werden.
        assertThrows(
            static fn () => $handler->grantDetailed('Bewerbung', 'Vertretungen', RecruitmentPermissionPolicy::MANAGE_DELEGATIONS, 'flzrecruitment', 'group-eb'),
            \InvalidArgumentException::class,
        );
        $result = $handler->grantDetailed('Bewerbung', 'Vertretungen', RecruitmentPermissionPolicy::MANAGE_DELEGATIONS, 'flzrecruitment', 'group-hr');
        assertSame('["staff_hr"]', $result['after']);
    });

    TestRunner::test('listener registers the handler on the matrix event', static function () use ($makeConfig, $makeUsers, $makeSnapshot): void {
        $handler = new RecruitmentPermissionChangeHandler(new RecruitmentPermissionSettingsService($makeConfig(), $makeUsers(), new HandlerOrganizationService($makeSnapshot())));
        $listener = new RecruitmentPermissionChangeHandlerListener($handler);
        $event = new RegisterPermissionChangeHandlersEvent();

        $listener->handle($event);

        assertSame(['flzrecruitment' => $handler], $event->handlers());
    });
}
