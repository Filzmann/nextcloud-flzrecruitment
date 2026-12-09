<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\FlzRecruitment\Contract\InboundMailboxAdapter;
use Psr\Log\LoggerInterface;

/**
 * Führt den Abruf konfigurierter Bewerbungspostfächer aus und übergibt jede
 * Nachricht an die validierende MailInboxService-Grenze. Logs enthalten weder
 * Zugangsdaten noch Mailinhalte, sondern nur technische Schlüssel und Fehlerklassen.
 */
final class InboundMailboxFetchService {
    public const ACTOR = 'inbound-imap';

    public function __construct(
        private InboundMailboxSettingsService $settings,
        private InboundMailboxAdapter $adapter,
        private MailInboxService $inbox,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string,mixed> $mailbox Konfiguration aus InboundMailboxSettingsService::list()
     * @return array{technicalKey: string, imported: int, skipped: int, error: ?string}
     */
    public function fetchMailbox(array $mailbox): array {
        $key = (string)$mailbox['technicalKey'];
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
        $state = $this->settings->state($key);
        $state['lastRunAt'] = $now->format(DATE_ATOM);
        $imported = 0;
        $skipped = 0;
        try {
            $password = $this->settings->secret($key);
            if ($password === null) {
                throw new \OCA\FlzRecruitment\Exception\InboundMailboxException('Es ist kein Postfachpasswort hinterlegt.');
            }
            $sinceUid = $state['uidValidity'] === null ? null : (int)$state['lastUid'];
            $result = $this->adapter->fetchNewMessages($mailbox, $password, $sinceUid);
            if ($state['uidValidity'] !== null && $result['uidValidity'] !== $state['uidValidity']) {
                // Das Postfach wurde serverseitig neu aufgebaut; eine vollständige Abfrage ist fachlich durch Duplikaterkennung abgesichert.
                $result = $this->adapter->fetchNewMessages($mailbox, $password, null);
            }
            foreach ($result['messages'] as $mail) {
                try {
                    if ($this->inbox->import($mail, self::ACTOR)['imported']) {
                        $imported++;
                    } else {
                        $skipped++;
                    }
                } catch (\Throwable $error) {
                    $skipped++;
                    $this->logger->warning('Eine Postfachnachricht wurde nicht importiert.', [
                        'mailboxKey' => $key,
                        'exceptionClass' => $error::class,
                    ]);
                }
            }
            $skipped += count($result['errors']);
            $state['lastUid'] = $result['lastUid'];
            $state['uidValidity'] = $result['uidValidity'];
            $state['lastSuccessAt'] = $now->format(DATE_ATOM);
            $state['lastError'] = null;
        } catch (\Throwable $error) {
            $state['lastError'] = $error::class;
            $this->logger->error('Der Abruf des Bewerbungspostfachs ist fehlgeschlagen.', [
                'mailboxKey' => $key,
                'exceptionClass' => $error::class,
            ]);
        }
        $state['imported'] = (int)$state['imported'] + $imported;
        $state['skipped'] = (int)$state['skipped'] + $skipped;
        $this->settings->saveState($key, $state);
        return ['technicalKey' => $key, 'imported' => $imported, 'skipped' => $skipped, 'error' => $state['lastError']];
    }

    /** @return list<array{technicalKey: string, imported: int, skipped: int, error: ?string}> */
    public function fetchAllEnabled(): array {
        $results = [];
        foreach ($this->settings->list()['mailboxes'] as $mailbox) {
            if (!($mailbox['enabled'] ?? false)) {
                continue;
            }
            try {
                $results[] = $this->fetchMailbox($mailbox);
            } catch (\Throwable $error) {
                $key = (string)$mailbox['technicalKey'];
                $this->logger->error('Der Abruf des Bewerbungspostfachs ist fehlgeschlagen.', [
                    'mailboxKey' => $key,
                    'exceptionClass' => $error::class,
                ]);
                $results[] = ['technicalKey' => $key, 'imported' => 0, 'skipped' => 0, 'error' => $error::class];
            }
        }
        return $results;
    }

    /**
     * Read-only Verbindungstest einer ad-hoc übergebenen Konfiguration; speichert nichts.
     *
     * @param array<string,mixed> $input
     */
    public function testAdHoc(array $input, string $password): void {
        $config = $this->settings->validateAdHoc($input);
        $this->adapter->testConnection($config, $password);
    }
}
