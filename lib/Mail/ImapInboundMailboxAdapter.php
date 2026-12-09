<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Mail;

use DateTimeImmutable;
use DateTimeZone;
use OCA\FlzRecruitment\Contract\InboundMailboxAdapter;
use OCA\FlzRecruitment\Exception\InboundMailboxException;

/**
 * IMAP-Empfangsadapter für Bewerbungspostfächer. Deckt Kopano und
 * Standard-IMAP über dieselbe öffentliche Protokollschnittstelle ab;
 * providerabhängige Unterschiede (TLS-Pflicht, Servervorgabe) werden
 * ausschließlich in der validierten Konfiguration vorgenommen.
 */
final class ImapInboundMailboxAdapter implements InboundMailboxAdapter {
    private const MAX_MESSAGES = 25;
    private const MAX_MESSAGE_BYTES = 12 * 1024 * 1024;

    private ?\Closure $streamFactory;

    /** @param null|callable(string, int): resource $streamFactory nur für Tests */
    public function __construct(
        private ?MimeMailParser $parser = null,
        ?callable $streamFactory = null,
    ) {
        $this->streamFactory = $streamFactory === null ? null : \Closure::fromCallable($streamFactory);
    }

    public function testConnection(array $config, string $password): void {
        $connection = $this->connect($config, $password);
        try {
            $connection->select((string)($config['mailbox'] ?? 'INBOX'));
        } finally {
            $connection->logout();
        }
    }

    public function fetchNewMessages(array $config, string $password, ?int $sinceUid, int $maxMessages = self::MAX_MESSAGES): array {
        $maxMessages = max(1, min(self::MAX_MESSAGES, $maxMessages));
        $connection = $this->connect($config, $password);
        try {
            $selected = $connection->select((string)($config['mailbox'] ?? 'INBOX'));
            $uids = array_slice($connection->searchUids($sinceUid), 0, $maxMessages);
            $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
            $parser = $this->parser ?? new MimeMailParser();
            $messages = [];
            $errors = [];
            $lastUid = $sinceUid ?? 0;
            foreach ($uids as $uid) {
                try {
                    $raw = $connection->fetchRaw($uid);
                    if (strlen($raw) > self::MAX_MESSAGE_BYTES) {
                        throw new InboundMailboxException('Die Nachricht überschreitet die Größengrenze.');
                    }
                    $parsed = $parser->parse($raw, $now);
                    $messages[] = $parsed + [
                        'mailbox' => [
                            'technicalKey' => (string)$config['technicalKey'],
                            'label' => (string)$config['label'],
                            'address' => (string)$config['address'],
                        ],
                    ];
                } catch (\Throwable $error) {
                    // Einzelne unleserliche Nachrichten dürfen den Abruf nicht stoppen; nur die Fehlerklasse wird vermerkt.
                    $errors[] = $error::class;
                }
                $lastUid = max($lastUid, $uid);
            }
            return [
                'messages' => $messages,
                'lastUid' => $lastUid,
                'uidValidity' => $selected['uidValidity'],
                'errors' => $errors,
            ];
        } finally {
            $connection->logout();
        }
    }

    /** @param array<string,mixed> $config */
    private function connect(array $config, string $password): ImapConnection {
        try {
            $connection = new ImapConnection(
                (string)$config['host'],
                (int)$config['port'],
                (string)$config['security'],
                20,
                $this->streamFactory,
            );
            $connection->connect();
            $connection->login((string)$config['username'], $password);
            return $connection;
        } catch (InboundMailboxException $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new InboundMailboxException('Die Postfachverbindung ist fehlgeschlagen.', 0, $error);
        }
    }
}
