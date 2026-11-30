<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application {
            public const APP_ID = 'flzrecruitment';
        }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface {
            public function error(string $message, array $context = []): void;
            public function warning(string $message, array $context = []): void;
        }
    }
}

namespace {
    use OCA\FlzRecruitment\Contract\InboundMailboxAdapter;
    use OCA\FlzRecruitment\Contract\MailAttachmentStorage;
    use OCA\FlzRecruitment\Contract\MailInboxStore;
    use OCA\FlzRecruitment\Contract\PdfTextExtractor;
    use OCA\FlzRecruitment\Exception\InboundMailboxException;
    use OCA\FlzRecruitment\Service\ApplicationMailFieldExtractor;
    use OCA\FlzRecruitment\Service\InboundMailboxFetchService;
    use OCA\FlzRecruitment\Service\InboundMailboxSettingsService;
    use OCA\FlzRecruitment\Service\MailInboxService;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertTrue;

    final class FetchAppConfig implements \OCP\IAppConfig {
        /** @var array<string,array<string,string>> */
        public array $values = [];
        public function getValueString(string $appId, string $key, string $default = ''): string {
            return $this->values[$appId][$key] ?? $default;
        }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false, bool $sensitive = false): void {
            $this->values[$appId][$key] = $value;
        }
    }

    final class FetchCrypto implements \OCP\Security\ICrypto {
        public function encrypt(string $plaintext): string {
            return 'enc:' . base64_encode($plaintext);
        }
        public function decrypt(string $ciphertext): string {
            return (string)base64_decode(substr($ciphertext, 4), true);
        }
    }

    final class FetchLogger implements \Psr\Log\LoggerInterface {
        /** @var list<array{string,array<string,mixed>}> */
        public array $records = [];
        public function error(string $message, array $context = []): void { $this->records[] = ['error', $context]; }
        public function warning(string $message, array $context = []): void { $this->records[] = ['warning', $context]; }
    }

    final class FakeInboundAdapter implements InboundMailboxAdapter {
        /** @var list<array<string,mixed>> */
        public array $fetchCalls = [];
        /** @var list<array<string,mixed>> */
        public array $testCalls = [];
        /** @var list<array{messages: list<array<string,mixed>>, lastUid: int, uidValidity: int, errors: list<string>}> */
        public array $results = [];
        public bool $failTest = false;
        public function testConnection(array $config, string $password): void {
            $this->testCalls[] = ['config' => $config, 'password' => $password];
            if ($this->failTest) {
                throw new InboundMailboxException('abgelehnt');
            }
        }
        public function fetchNewMessages(array $config, string $password, ?int $sinceUid, int $maxMessages = 25): array {
            $this->fetchCalls[] = ['config' => $config, 'password' => $password, 'sinceUid' => $sinceUid];
            if ($this->results === []) {
                throw new InboundMailboxException('kein Skript');
            }
            return array_shift($this->results);
        }
    }

    final class FetchMailAttachmentStorage implements MailAttachmentStorage {
        /** @var array<string,string> */
        public array $files = [];
        public function store(int $messageId, string $contentHash, string $content): string {
            $path = "mail-inbox/message-{$messageId}/{$contentHash}.pdf";
            $this->files[$path] = $content;
            return $path;
        }
        public function read(string $storagePath): string { return $this->files[$storagePath]; }
    }

    final class FetchPdfExtractor implements PdfTextExtractor {
        public function available(): bool { return false; }
        public function engineLabel(): string { return 'keiner'; }
        public function extract(string $pdfContent): string { return ''; }
    }

    final class FetchInboxStore implements MailInboxStore {
        /** @var array<int,array<string,mixed>> */
        public array $messages = [];
        /** @var array<string,int> */
        private array $mailboxes = [];
        public function ensureMailbox(array $mailbox): int {
            return $this->mailboxes[$mailbox['technicalKey']] ??= count($this->mailboxes) + 1;
        }
        public function findMessageByIdentity(int $mailboxId, ?string $externalMessageId, string $contentHash): ?array {
            foreach ($this->messages as $message) {
                if ($message['mailboxId'] === $mailboxId
                    && ($message['contentHash'] === $contentHash || ($externalMessageId !== null && $message['externalMessageId'] === $externalMessageId))) {
                    return $message;
                }
            }
            return null;
        }
        public function createInboxMessage(array $message): int {
            $id = count($this->messages) + 1;
            $this->messages[$id] = ['id' => $id, 'version' => 1, 'attachments' => []] + $message;
            return $id;
        }
        public function addInboxAttachment(int $messageId, array $attachment): int {
            $this->messages[$messageId]['attachments'][] = $attachment;
            return count($this->messages[$messageId]['attachments']);
        }
        public function markInboxImportError(int $messageId, string $actorUid): void { $this->messages[$messageId]['state'] = 'error'; }
        public function inboxMessage(int $messageId): array { return $this->messages[$messageId]; }
        public function inboxMessages(): array { return array_values($this->messages); }
        public function inboxMessagesForApplication(int $applicationId): array { return []; }
        public function inboxApplicationExists(int $applicationId): bool { return false; }
        public function inboxJobExists(int $jobId): bool { return false; }
        public function assignInboxMessage(int $messageId, int $applicationId, int $expectedVersion, string $actorUid, array $hiringDefaults = [], array $applicationDefaults = []): array { return $this->messages[$messageId]; }
        public function createAndAssignInboxApplication(int $messageId, int $expectedVersion, string $actorUid, array $person, array $application, array $hiringDefaults = [], array $applicationDefaults = []): array {
            return ['personId' => 1, 'applicationId' => 100, 'message' => $this->messages[$messageId]];
        }
        public function ignoreInboxMessage(int $messageId, int $expectedVersion, string $actorUid): array { return $this->messages[$messageId]; }
    }

    function fetchMail(string $id, string $sender = 'alex@example.invalid'): array {
        return [
            'mailbox' => ['technicalKey' => 'bewerbung', 'label' => 'Website-Bewerbungen', 'address' => 'bewerbung@example.org'],
            'externalMessageId' => "<{$id}@example.org>",
            'senderAddress' => $sender,
            'recipients' => ['bewerbung@example.org'],
            'subject' => "Bewerbung {$id}",
            'receivedAt' => '2026-08-02T09:00:00+02:00',
            'bodyText' => "Name: Alex\nE-Mail: {$sender}",
            'attachments' => [],
        ];
    }

    function mailboxConfig(): array {
        return [
            'technicalKey' => 'bewerbung',
            'label' => 'Website-Bewerbungen',
            'address' => 'bewerbung@example.org',
            'provider' => 'imap',
            'host' => 'imap.example.org',
            'port' => 993,
            'security' => 'ssl',
            'username' => 'bewerbung@example.org',
            'mailbox' => 'INBOX',
            'enabled' => true,
        ];
    }

    function fetchFixture(?FakeInboundAdapter &$adapter = null, ?FetchInboxStore &$store = null, ?FetchLogger &$logger = null, ?InboundMailboxSettingsService &$settings = null): InboundMailboxFetchService {
        $config = new FetchAppConfig();
        $settings = new InboundMailboxSettingsService($config, new FetchCrypto());
        $settings->save(mailboxConfig(), 'geheim', 0);
        $adapter = new FakeInboundAdapter();
        $store = new FetchInboxStore();
        $logger = new FetchLogger();
        $inbox = new MailInboxService(new ApplicationMailFieldExtractor(), $store, new FetchMailAttachmentStorage(), new FetchPdfExtractor());
        return new InboundMailboxFetchService($settings, $adapter, $inbox, $logger);
    }

    TestRunner::test('fetch imports new messages, tracks uid state and deduplicates on the next run', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $mailbox = $settings->list()['mailboxes'][0];

        $adapter->results[] = ['messages' => [fetchMail('m1'), fetchMail('m2', 'b@example.invalid')], 'lastUid' => 2, 'uidValidity' => 42, 'errors' => []];
        $first = $service->fetchMailbox($mailbox);
        assertSame(['technicalKey' => 'bewerbung', 'imported' => 2, 'skipped' => 0, 'error' => null], $first);
        assertSame(2, count($store->messages));
        assertSame(null, $adapter->fetchCalls[0]['sinceUid']);
        assertSame('geheim', $adapter->fetchCalls[0]['password']);

        $adapter->results[] = ['messages' => [fetchMail('m1'), fetchMail('m3', 'c@example.invalid')], 'lastUid' => 3, 'uidValidity' => 42, 'errors' => []];
        $second = $service->fetchMailbox($mailbox);
        assertSame(2, $adapter->fetchCalls[1]['sinceUid'], 'Zweiter Lauf nutzt lastUid als Watermark.');
        assertSame(1, $second['imported'], 'Duplikat wird fachlich gefiltert.');
        assertSame(1, $second['skipped']);
        assertSame(3, count($store->messages));

        $state = $settings->state('bewerbung');
        assertSame(42, $state['uidValidity']);
        assertSame(3, $state['lastUid']);
        assertSame(null, $state['lastError']);
        assertTrue($state['lastSuccessAt'] !== null);
        assertSame(3, $state['imported']);
        assertTrue($logger->records === []);
    });

    TestRunner::test('fetch rescans fully when the server uid validity changed', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $mailbox = $settings->list()['mailboxes'][0];
        $adapter->results[] = ['messages' => [fetchMail('m1')], 'lastUid' => 1, 'uidValidity' => 42, 'errors' => []];
        $service->fetchMailbox($mailbox);

        $adapter->results[] = ['messages' => [], 'lastUid' => 0, 'uidValidity' => 43, 'errors' => []];
        $adapter->results[] = ['messages' => [fetchMail('m1')], 'lastUid' => 1, 'uidValidity' => 43, 'errors' => []];
        $result = $service->fetchMailbox($mailbox);
        assertSame(3, count($adapter->fetchCalls), 'Bei UIDVALIDITY-Wechsel wird erneut vollständig abgefragt.');
        assertSame(1, $adapter->fetchCalls[1]['sinceUid']);
        assertSame(null, $adapter->fetchCalls[2]['sinceUid']);
        assertSame(0, $result['imported'], 'Duplikat nach Rescan wird gefiltert.');
        assertSame(43, $settings->state('bewerbung')['uidValidity']);
    });

    TestRunner::test('fetch records adapter failure in state and logs only technical context', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $mailbox = $settings->list()['mailboxes'][0];
        $adapter->results = [];
        $result = $service->fetchMailbox($mailbox);
        assertSame(InboundMailboxException::class, $result['error']);
        assertSame(InboundMailboxException::class, $settings->state('bewerbung')['lastError']);
        assertSame(1, count($logger->records));
        [$level, $context] = $logger->records[0];
        assertSame('error', $level);
        assertSame('bewerbung', $context['mailboxKey']);
        assertTrue(!str_contains(json_encode($context) ?? '', 'geheim'), 'Logs dürfen keine Zugangsdaten enthalten.');
    });

    TestRunner::test('fetch skips invalid messages and still imports the valid one', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $mailbox = $settings->list()['mailboxes'][0];
        $broken = fetchMail('broken', 'keine-adresse');
        $adapter->results[] = ['messages' => [$broken, fetchMail('ok')], 'lastUid' => 2, 'uidValidity' => 7, 'errors' => [InboundMailboxException::class]];
        $result = $service->fetchMailbox($mailbox);
        assertSame(1, $result['imported']);
        assertSame(2, $result['skipped'], 'Ungültige Nachricht plus Adapterfehler zählen als übersprungen.');
        assertSame(1, count($store->messages));
        assertSame('warning', $logger->records[0][0]);
    });

    TestRunner::test('fetchAllEnabled only runs enabled mailboxes and isolates failures', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $settings->save(array_merge(mailboxConfig(), ['technicalKey' => 'passiv', 'label' => 'Passiv', 'enabled' => false]), 'x', 1);
        $settings->save(array_merge(mailboxConfig(), ['technicalKey' => 'zwei', 'label' => 'Zweites', 'address' => 'zwei@example.org', 'username' => 'zwei@example.org']), 'y', 2);

        $adapter->results[] = ['messages' => [fetchMail('a')], 'lastUid' => 1, 'uidValidity' => 1, 'errors' => []];
        // Für das zweite Postfach ist kein Ergebnis skriptiert; der Fake wirft damit gezielt.
        $results = $service->fetchAllEnabled();
        assertSame(2, count($results), 'Nur aktivierte Postfächer laufen.');
        assertSame('bewerbung', $results[0]['technicalKey']);
        assertSame(1, $results[0]['imported']);
        assertSame('zwei', $results[1]['technicalKey']);
        assertSame(InboundMailboxException::class, $results[1]['error']);
    });

    TestRunner::test('ad-hoc connection test validates input and never persists the password', static function (): void {
        $service = fetchFixture($adapter, $store, $logger, $settings);
        $input = array_merge(mailboxConfig(), ['host' => 'mail.adberlin.org', 'provider' => 'kopano']);
        $service->testAdHoc($input, 'neu-geheim');
        assertSame(1, count($adapter->testCalls));
        assertSame('neu-geheim', $adapter->testCalls[0]['password']);
        assertSame('mail.adberlin.org', $adapter->testCalls[0]['config']['host']);
        assertSame('geheim', $settings->secret('bewerbung'), 'Der gespeicherte Abruf muss unverändert bleiben.');
        assertSame(1, $settings->list()['revision']);
    });
}
