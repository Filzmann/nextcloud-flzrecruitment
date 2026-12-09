<?php

declare(strict_types=1);

namespace OCP {
    interface IRequest {}
}

namespace OCP\AppFramework {
    class Controller {
        public function __construct(string $appName, \OCP\IRequest $request) {}
    }
    final class Http {
        public const STATUS_OK = 200;
        public const STATUS_CREATED = 201;
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_NOT_FOUND = 404;
        public const STATUS_CONFLICT = 409;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }
}

namespace OCP\AppFramework\Http {
    final class JSONResponse {
        public function __construct(private array $data = [], private int $status = 200) {}
        public function getData(): array { return $this->data; }
        public function getStatus(): int { return $this->status; }
    }
}

namespace OCP\AppFramework\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_METHOD)] final class NoAdminRequired {}
}

namespace Psr\Log {
    interface LoggerInterface {
        public function error(string $message, array $context = []): void;
    }
}

namespace OCA\FlzRecruitment\AppInfo {
    final class Application { public const APP_ID = 'flzrecruitment'; }
}

namespace OCA\FlzRecruitment\Service {
    final class RecruitmentAccessService {
        public bool $isAdmin = false;
        public function isNextcloudAdmin(): bool { return $this->isAdmin; }
    }

    final class InboundMailboxFetchService {
        /** @var list<array<string,mixed>> */
        public array $testCalls = [];
        /** @var list<string> */
        public array $fetchCalls = [];
        public bool $failTest = false;
        public function testAdHoc(array $input, string $password): void {
            $this->testCalls[] = ['input' => $input, 'password' => $password];
            if ($this->failTest) {
                throw new \OCA\FlzRecruitment\Exception\InboundMailboxException('Verbindung abgelehnt.');
            }
        }
        public function fetchMailbox(array $mailbox): array {
            $this->fetchCalls[] = (string)$mailbox['technicalKey'];
            return ['technicalKey' => (string)$mailbox['technicalKey'], 'imported' => 1, 'skipped' => 0, 'error' => null];
        }
    }
}

namespace {
    use OCA\FlzRecruitment\Controller\InboundMailboxAdminController;
    use OCA\FlzRecruitment\Service\InboundMailboxFetchService;
    use OCA\FlzRecruitment\Service\InboundMailboxSettingsService;
    use OCA\FlzRecruitment\Service\RecruitmentAccessService;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertTrue;

    final class CtrlAppConfig implements \OCP\IAppConfig {
        /** @var array<string,array<string,string>> */
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$appId][$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false, bool $sensitive = false): void {
            $this->values[$appId][$key] = $value;
        }
    }

    final class CtrlCrypto implements \OCP\Security\ICrypto {
        public function encrypt(string $plaintext): string { return 'enc:' . base64_encode($plaintext); }
        public function decrypt(string $ciphertext): string { return (string)base64_decode(substr($ciphertext, 4), true); }
    }

    final class CtrlLogger implements \Psr\Log\LoggerInterface {
        public function error(string $message, array $context = []): void {}
    }

    function controller(bool $isAdmin, ?RecruitmentAccessService &$access = null, ?InboundMailboxSettingsService &$settings = null, ?InboundMailboxFetchService &$fetch = null): InboundMailboxAdminController {
        $access = new RecruitmentAccessService();
        $access->isAdmin = $isAdmin;
        $settings = new InboundMailboxSettingsService(new CtrlAppConfig(), new CtrlCrypto());
        $fetch = new InboundMailboxFetchService();
        return new InboundMailboxAdminController(new class implements \OCP\IRequest {}, $access, $settings, $fetch, new CtrlLogger());
    }

    function mailboxPayload(array $overrides = []): array {
        return array_merge([
            'technicalKey' => 'bewerbung',
            'label' => 'Website-Bewerbungen',
            'address' => 'bewerbung@example.org',
            'provider' => 'kopano',
            'host' => 'mail.adberlin.org',
            'port' => 993,
            'security' => 'ssl',
            'username' => 'bewerbung@example.org',
            'password' => 'geheim',
            'enabled' => true,
            'revision' => 0,
        ], $overrides);
    }

    TestRunner::test('inbound mailbox admin routes reject non-admins with 403', static function (): void {
        $c = controller(false, $access, $settings);
        $p = mailboxPayload();
        assertSame(403, $c->listMailboxes()->getStatus());
        assertSame(403, $c->createMailbox($p['technicalKey'], $p['label'], $p['address'], $p['provider'], $p['host'], $p['port'], $p['security'], $p['username'], $p['password'], $p['enabled'], $p['revision'])->getStatus());
        assertSame(403, $c->deleteMailbox('bewerbung', 0)->getStatus());
        assertSame(403, $c->testMailbox('imap', 'imap.example.org', 143, 'starttls', 'u', 'p')->getStatus());
        assertSame(403, $c->fetchMailbox('bewerbung')->getStatus());
        assertSame(403, $c->saveDefaults('mail.example.org')->getStatus());
        assertTrue($settings->list()['mailboxes'] === []);
    });

    TestRunner::test('admin can create, list, update and delete a kopano mailbox without secret leakage', static function (): void {
        $c = controller(true, $access, $settings, $fetch);
        $p = mailboxPayload();
        $created = $c->createMailbox($p['technicalKey'], $p['label'], $p['address'], $p['provider'], $p['host'], $p['port'], $p['security'], $p['username'], $p['password'], $p['enabled'], $p['revision']);
        assertSame(201, $created->getStatus());
        assertSame('bewerbung', $created->getData()['technicalKey']);
        assertSame(1, $created->getData()['revision']);
        assertTrue(!str_contains(json_encode($created->getData()) ?? '', 'geheim'), 'Antworten dürfen das Passwort nicht enthalten.');

        $list = $c->listMailboxes();
        assertSame(200, $list->getStatus());
        assertSame(1, count($list->getData()['mailboxes']));
        assertSame(true, $list->getData()['mailboxes'][0]['hasSecret']);
        assertTrue(!array_key_exists('password', $list->getData()['mailboxes'][0]));

        $conflict = $c->updateMailbox('bewerbung', 'Neu', $p['address'], 'kopano', $p['host'], 993, 'ssl', $p['username'], '', false, 0);
        assertSame(409, $conflict->getStatus(), 'Falsche Revision muss einen Konflikt melden.');

        $updated = $c->updateMailbox('bewerbung', 'Neu', $p['address'], 'kopano', $p['host'], 993, 'ssl', $p['username'], '', false, 1);
        assertSame(200, $updated->getStatus());
        assertSame('Neu', $updated->getData()['label']);
        assertSame(false, $updated->getData()['enabled']);
        assertSame('geheim', $settings->secret('bewerbung'), 'Update ohne Passwort behält das Secret.');

        $deleted = $c->deleteMailbox('bewerbung', 2);
        assertSame(200, $deleted->getStatus());
        assertSame([], $c->listMailboxes()->getData()['mailboxes']);
        assertSame(404, $c->deleteMailbox('bewerbung', 3)->getStatus());
    });

    TestRunner::test('admin validation and ad-hoc test are mapped to 400 and never persist', static function (): void {
        $c = controller(true, $access, $settings, $fetch);
        $p = mailboxPayload(['security' => 'none']);
        $response = $c->createMailbox($p['technicalKey'], $p['label'], $p['address'], $p['provider'], $p['host'], $p['port'], $p['security'], $p['username'], $p['password'], $p['enabled'], $p['revision']);
        assertSame(400, $response->getStatus(), 'Kopano ohne TLS muss abgelehnt werden.');
        assertTrue($settings->list()['mailboxes'] === []);

        $ok = $c->testMailbox('imap', 'imap.example.org', 143, 'starttls', 'user@example.org', 'pw');
        assertSame(200, $ok->getStatus());
        assertSame(1, count($fetch->testCalls));
        assertSame('pw', $fetch->testCalls[0]['password']);
        assertSame(0, $settings->revision(), 'Der Test darf nichts speichern.');

        $fetch->failTest = true;
        $failed = $c->testMailbox('imap', 'imap.example.org', 143, 'starttls', 'user@example.org', 'pw');
        assertSame(400, $failed->getStatus());
        assertSame('Verbindung abgelehnt.', $failed->getData()['message']);
    });

    TestRunner::test('manual fetch runs the configured mailbox and reports its state', static function (): void {
        $c = controller(true, $access, $settings, $fetch);
        $p = mailboxPayload();
        $c->createMailbox($p['technicalKey'], $p['label'], $p['address'], $p['provider'], $p['host'], $p['port'], $p['security'], $p['username'], $p['password'], $p['enabled'], $p['revision']);

        $result = $c->fetchMailbox('bewerbung');
        assertSame(200, $result->getStatus());
        assertSame(['bewerbung'], $fetch->fetchCalls);
        assertSame(1, $result->getData()['imported']);
        assertTrue(is_array($result->getData()['state']));
        assertSame(404, $c->fetchMailbox('unbekannt')->getStatus());
    });

    TestRunner::test('kopano default host is readable and writable by admins only', static function (): void {
        $c = controller(true, $access, $settings);
        assertSame('', $c->defaults()->getData()['kopanoDefaultHost']);
        $saved = $c->saveDefaults(' Mail.Adberlin.ORG ');
        assertSame('mail.adberlin.org', $saved->getData()['kopanoDefaultHost']);
        assertSame('mail.adberlin.org', $c->defaults()->getData()['kopanoDefaultHost']);
        assertSame(400, $c->saveDefaults('kein host!')->getStatus());
    });
}
