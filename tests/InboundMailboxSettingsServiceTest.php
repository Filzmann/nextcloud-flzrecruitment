<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application {
            public const APP_ID = 'flzrecruitment';
        }
    }
}

namespace {
    use OCA\FlzRecruitment\Exception\ConflictException;
    use OCA\FlzRecruitment\Exception\NotFoundException;
    use OCA\FlzRecruitment\Exception\ValidationException;
    use OCA\FlzRecruitment\Service\InboundMailboxSettingsService;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertThrows;
    use function RecruitmentTests\assertTrue;

    final class FakeAppConfig implements \OCP\IAppConfig {
        /** @var array<string,array<string,string>> */
        public array $values = [];
        /** @var array<string,bool> */
        public array $sensitiveKeys = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$appId][$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false, bool $sensitive = false): void {
            $this->values[$appId][$key] = $value;
            $this->sensitiveKeys[$appId . '/' . $key] = $sensitive;
        }
    }

    final class FakeCrypto implements \OCP\Security\ICrypto {
        public function encrypt(string $plaintext): string {
            return 'enc:' . base64_encode($plaintext);
        }
        public function decrypt(string $ciphertext): string {
            if (!str_starts_with($ciphertext, 'enc:')) {
                throw new RuntimeException('beschädigt');
            }
            return (string)base64_decode(substr($ciphertext, 4), true);
        }
    }

    function settingsService(FakeAppConfig &$config = null): InboundMailboxSettingsService {
        $config = new FakeAppConfig();
        return new InboundMailboxSettingsService($config, new FakeCrypto());
    }

    function kopanoInput(): array {
        return [
            'technicalKey' => 'bewerbung',
            'label' => 'Website-Bewerbungen',
            'address' => 'bewerbung@example.org',
            'provider' => 'kopano',
            'host' => '',
            'port' => 0,
            'security' => 'ssl',
            'username' => 'bewerbung@example.org',
            'enabled' => true,
        ];
    }

    TestRunner::test('inbound mailbox list starts empty and a kopano mailbox falls back to the admin default host', static function (): void {
        $service = settingsService($config);
        $service->saveKopanoDefaultHost('mail.adberlin.org');
        assertSame(['revision' => 0, 'kopanoDefaultHost' => 'mail.adberlin.org', 'mailboxes' => []], $service->list());

        $saved = $service->save(kopanoInput(), 'geheim', 0);
        assertSame('mail.adberlin.org', $saved['host']);
        assertSame(993, $saved['port']);
        assertSame('INBOX', $saved['mailbox']);

        $list = $service->list();
        assertSame(1, $list['revision']);
        assertSame(1, count($list['mailboxes']));
        assertSame(true, $list['mailboxes'][0]['hasSecret']);
        assertSame(['lastRunAt' => null, 'lastSuccessAt' => null, 'lastError' => null, 'lastUid' => 0, 'uidValidity' => null, 'imported' => 0, 'skipped' => 0], $list['mailboxes'][0]['state']);
        $encoded = json_encode($list, JSON_THROW_ON_ERROR);
        assertTrue(!str_contains($encoded, 'geheim'), 'Das Passwort darf nicht in der Liste erscheinen.');
        assertTrue(!str_contains($encoded, 'enc:'), 'Auch das verschlüsselte Secret darf nicht in der Liste erscheinen.');
        assertTrue($config->sensitiveKeys['flzrecruitment/inbound_mailbox_secret_bewerbung'] ?? false, 'Das Secret muss mit sensitivem Flag gespeichert werden.');
        assertSame('geheim', $service->secret('bewerbung'));
    });

    TestRunner::test('inbound mailbox validation rejects unsafe or invalid input without mutation', static function (): void {
        $service = settingsService($config);
        $service->saveKopanoDefaultHost('mail.adberlin.org');

        $bad = kopanoInput();
        $bad['technicalKey'] = 'Bad Key';
        assertThrows(static fn () => $service->save($bad, 'x', 0), ValidationException::class);

        $bad = kopanoInput();
        $bad['address'] = 'keine-adresse';
        assertThrows(static fn () => $service->save($bad, 'x', 0), ValidationException::class);

        $bad = kopanoInput();
        $bad['security'] = 'none';
        assertThrows(static fn () => $service->save($bad, 'x', 0), ValidationException::class);

        $bad = kopanoInput();
        $bad['host'] = 'kein host!';
        assertThrows(static fn () => $service->save($bad, 'x', 0), ValidationException::class);

        $bad = kopanoInput();
        $bad['port'] = 70000;
        assertThrows(static fn () => $service->save($bad, 'x', 0), ValidationException::class);

        assertThrows(static fn () => $service->save(kopanoInput(), '', 0), ValidationException::class);
        assertTrue(!isset($config->values['flzrecruitment']['inbound_mailboxes']), 'Fehlgeschlagene Validierung darf keine Postfachliste speichern.');
        assertTrue(!isset($config->values['flzrecruitment']['inbound_mailbox_secret_bewerbung']), 'Fehlgeschlagene Validierung darf kein Secret speichern.');

        $imap = kopanoInput();
        $imap['provider'] = 'imap';
        $imap['host'] = 'imap.example.org';
        $imap['security'] = 'starttls';
        $imap['port'] = 0;
        $saved = $service->save($imap, 'x', 0);
        assertSame(143, $saved['port']);
        assertSame('imap.example.org', $saved['host']);
    });

    TestRunner::test('inbound mailbox update keeps the stored secret on empty password and rotates on new password', static function (): void {
        $service = settingsService();
        $service->saveKopanoDefaultHost('mail.adberlin.org');
        $service->save(kopanoInput(), 'alt', 0);

        assertThrows(static fn () => $service->save(kopanoInput(), 'neu', 0), ConflictException::class);

        $updated = $service->save(array_merge(kopanoInput(), ['label' => 'Neu']), '', 1);
        assertSame('Neu', $updated['label']);
        assertSame('alt', $service->secret('bewerbung'), 'Leeres Passwort bei Update muss das Secret erhalten.');

        $service->save(array_merge(kopanoInput(), ['label' => 'Neu']), 'neu', 2);
        assertSame('neu', $service->secret('bewerbung'));
        assertSame(3, $service->list()['revision']);
    });

    TestRunner::test('inbound mailbox delete removes config, secret and state but rejects unknown keys', static function (): void {
        $service = settingsService($config);
        $service->saveKopanoDefaultHost('mail.adberlin.org');
        $service->save(kopanoInput(), 'geheim', 0);
        $service->saveState('bewerbung', ['lastUid' => 42, 'imported' => 3]);

        assertThrows(static fn () => $service->delete('unbekannt', 1), NotFoundException::class);
        assertThrows(static fn () => $service->delete('bewerbung', 0), ConflictException::class);

        $service->delete('bewerbung', 1);
        $list = $service->list();
        assertSame([], $list['mailboxes']);
        assertSame(null, $service->secret('bewerbung'));
        assertSame(0, $service->state('bewerbung')['lastUid']);
        assertSame('', $config->values['flzrecruitment']['inbound_mailbox_secret_bewerbung'] ?? null, 'Das Secret muss entfernt werden.');
    });

    TestRunner::test('kopano default host is validated and secret decryption is failure-safe', static function (): void {
        $service = settingsService($config);
        assertSame('', $service->kopanoDefaultHost());
        assertThrows(static fn () => $service->saveKopanoDefaultHost('kein host!'), ValidationException::class);
        assertSame('mail.example.org', $service->saveKopanoDefaultHost(' Mail.Example.ORG '));
        assertSame(null, $service->secret('unbekannt'));

        $config->values['flzrecruitment']['inbound_mailbox_secret_x'] = 'kaputt';
        assertSame(null, $service->secret('x'), 'Beschädigte Secrets dürfen nicht eskalieren.');
    });
}
