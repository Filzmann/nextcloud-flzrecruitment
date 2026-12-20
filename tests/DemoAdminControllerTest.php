<?php

declare(strict_types=1);

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        class Controller { public function __construct(string $appName, \OCP\IRequest $request) {} }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_INTERNAL_SERVER_ERROR = 500;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        final class JSONResponse {
            public function __construct(public array $data = [], public int $status = 200) {}
            public function getData(): array { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest {}
    }
    if (!interface_exists(IL10N::class)) {
        interface IL10N { public function t(string $text, array $parameters = []): string; }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function error(string|\Stringable $message, array $context = []): void; }
    }
}

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application { public const APP_ID = 'flzrecruitment'; }
    }
}

namespace OCA\FlzRecruitment\Service {
    if (!class_exists(RecruitmentDemoPackService::class, false)) {
        class RecruitmentDemoPackService {
            public int $installCalls = 0;
            public int $cleanupCalls = 0;
            public bool $throwOnCall = false;
            public function install(): array {
                $this->installCalls++;
                if ($this->throwOnCall) throw new \RuntimeException('SQL password=synthetic-secret');
                return ['accounts' => ['createdUsers' => 1], 'jobs' => 2, 'applications' => 4];
            }
            public function cleanup(): array {
                $this->cleanupCalls++;
                if ($this->throwOnCall) throw new \RuntimeException('SQL password=synthetic-secret');
                return ['jobs' => 2, 'deletedUsers' => 1, 'deletedGroups' => 1, 'keptGroups' => []];
            }
        }
    }
}

namespace {

    use OCA\FlzRecruitment\Controller\DemoAdminController;
    use OCA\FlzRecruitment\Service\RecruitmentDemoPackService;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertTrue;

    function demoControllerFixture(bool $admin): array {
        $request = new class implements IRequest {};
        $session = new class implements IUserSession {
            public function getUser(): ?IUser {
                return new class implements IUser {
                    public function getUID(): string { return 'admin-test'; }
                };
            }
        };
        $groups = new class($admin) implements IGroupManager {
            public function __construct(private bool $admin) {}
            public function isAdmin(string $uid): bool { return $this->admin && $uid === 'admin-test'; }
            public function get(string $gid): ?IGroup { return null; }
        };
        $logger = new class implements LoggerInterface {
            /** @var list<array<string,mixed>> */
            public array $errors = [];
            public function error(string|\Stringable $message, array $context = []): void {
                $this->errors[] = ['message' => (string)$message, 'context' => $context];
            }
        };
        $pack = new RecruitmentDemoPackService();
        return [new DemoAdminController($request, $session, $groups, $pack, $logger), $pack, $logger];
    }

    TestRunner::test('non-admin gets 403 for install and cleanup without any mutation', static function (): void {
        [$controller, $pack] = demoControllerFixture(false);
        foreach (['install', 'cleanup'] as $action) {
            $response = $controller->{$action}(true);
            assertSame(403, $response->getStatus());
        }
        assertSame(0, $pack->installCalls);
        assertSame(0, $pack->cleanupCalls);
    });

    TestRunner::test('admin must confirm with boolean true, anything else is 400 without mutation', static function (): void {
        [$controller, $pack] = demoControllerFixture(true);
        foreach ([false, 'true', '1', 1, null, []] as $manipulated) {
            assertSame(400, $controller->install($manipulated)->getStatus());
            assertSame(400, $controller->cleanup($manipulated)->getStatus());
        }
        assertSame(0, $pack->installCalls);
        assertSame(0, $pack->cleanupCalls);
    });

    TestRunner::test('confirmed admin install and cleanup return 200 with the pack result', static function (): void {
        [$controller, $pack] = demoControllerFixture(true);
        $install = $controller->install(true);
        assertSame(200, $install->getStatus());
        assertSame(1, $pack->installCalls);
        assertSame(2, $install->getData()['result']['jobs']);

        $cleanup = $controller->cleanup(true);
        assertSame(200, $cleanup->getStatus());
        assertSame(1, $pack->cleanupCalls);
        assertSame(1, $cleanup->getData()['result']['deletedUsers']);
    });

    TestRunner::test('pack failures become 500 with a logged error and a generic client message', static function (): void {
        [$controller, $pack, $logger] = demoControllerFixture(true);
        $pack->throwOnCall = true;
        $response = $controller->install(true);
        assertSame(500, $response->getStatus());
        assertTrue(!str_contains(json_encode($response->getData()), 'synthetic-secret'), 'Interne Details duerfen nicht an den Client gehen.');
        assertSame(1, count($logger->errors));
    });
}
