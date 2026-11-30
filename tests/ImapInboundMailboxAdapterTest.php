<?php

declare(strict_types=1);

namespace {
    use OCA\FlzRecruitment\Exception\InboundMailboxException;
    use OCA\FlzRecruitment\Mail\ImapInboundMailboxAdapter;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertThrows;
    use function RecruitmentTests\assertTrue;

    function adapterConfig(): array {
        return [
            'technicalKey' => 'bewerbung',
            'label' => 'Website-Bewerbungen',
            'address' => 'bewerbung@example.org',
            'provider' => 'kopano',
            'host' => 'mail.adberlin.org',
            'port' => 993,
            'security' => 'ssl',
            'username' => 'bewerbung@example.org',
            'mailbox' => 'INBOX',
            'enabled' => true,
        ];
    }

    function rawMail(string $id, string $from): string {
        return "From: {$from}\r\nTo: bewerbung@example.org\r\nSubject: Bewerbung {$id}\r\n"
            . "Date: Sun, 02 Aug 2026 09:15:00 +0200\r\nMessage-ID: <{$id}@example.org>\r\n"
            . "Content-Type: text/plain; charset=utf-8\r\n\r\nHallo {$id},\r\n";
    }

    /**
     * Baut ein Socket-Paar und schreibt das komplette Server-Transkript vorab;
     * die IMAP-Tags des Adapters sind deterministisch (a1, a2, ...).
     *
     * @param list<string> $fetchRaws rohe Nachrichten je UID
     * @return array{0: ImapInboundMailboxAdapter, 1: object, 2: resource}
     */
    function scriptedAdapter(array $fetchRaws, bool $loginOk = true, ?int $uidValidity = 42): array {
        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        stream_set_timeout($client, 5);
        $transcript = "* OK IMAP4rev1 ready\r\n";
        $transcript .= $loginOk ? "a1 OK LOGIN completed\r\n" : "a1 NO LOGIN failed\r\n";
        $transcript .= "* 2 EXISTS\r\n* OK [UIDVALIDITY " . ($uidValidity ?? 42) . "]\r\n* OK [UIDNEXT 3]\r\n";
        $transcript .= "a2 OK SELECT completed\r\n";
        $transcript .= "* SEARCH 1 2\r\na3 OK SEARCH completed\r\n";
        $tag = 4;
        foreach ($fetchRaws as $raw) {
            $transcript .= "* " . ($tag - 3) . " FETCH (BODY[] {" . strlen($raw) . "}\r\n" . $raw . "\r\n)\r\n";
            $transcript .= "a{$tag} OK FETCH completed\r\n";
            $tag++;
        }
        $transcript .= "a{$tag} OK LOGOUT completed\r\n";
        fwrite($server, $transcript);
        $spy = new stdClass();
        $spy->remote = '';
        $adapter = new ImapInboundMailboxAdapter(null, static function (string $remote, int $timeout) use ($client, $spy) {
            $spy->remote = $remote;
            return $client;
        });
        return [$adapter, $spy, $server];
    }

    TestRunner::test('imap adapter fetches and normalizes new messages with mailbox identity', static function (): void {
        [$adapter, $spy, $server] = scriptedAdapter([rawMail('m1', 'mara.muster@example.org'), rawMail('m2', 'noah.beispiel@example.org')]);
        $result = $adapter->fetchNewMessages(adapterConfig(), 'geheim', null);
        fclose($server);
        assertSame('ssl://mail.adberlin.org:993', $spy->remote);
        assertSame(42, $result['uidValidity']);
        assertSame(2, $result['lastUid']);
        assertSame([], $result['errors']);
        assertSame(2, count($result['messages']));
        assertSame('bewerbung', $result['messages'][0]['mailbox']['technicalKey']);
        assertSame('bewerbung@example.org', $result['messages'][0]['mailbox']['address']);
        assertSame('mara.muster@example.org', $result['messages'][0]['senderAddress']);
        assertSame('<m1@example.org>', $result['messages'][0]['externalMessageId']);
        assertSame("Hallo m1,", $result['messages'][0]['bodyText']);
        assertSame('noah.beispiel@example.org', $result['messages'][1]['senderAddress']);
    });

    TestRunner::test('imap adapter test connection logs in and selects the inbox', static function (): void {
        [$adapter, $spy, $server] = scriptedAdapter([]);
        $adapter->testConnection(adapterConfig(), 'geheim');
        fclose($server);
        assertSame('ssl://mail.adberlin.org:993', $spy->remote);
        assertTrue(true);
    });

    TestRunner::test('imap adapter rejects failed login without leaking credentials', static function (): void {
        [$adapter, $spy, $server] = scriptedAdapter([], false);
        try {
            $adapter->testConnection(adapterConfig(), 'geheim');
            throw new RuntimeException('Login-Fehler wurde nicht gemeldet.');
        } catch (InboundMailboxException $error) {
            assertTrue(!str_contains($error->getMessage(), 'geheim'), 'Zugangsdaten dürfen nicht in der Fehlermeldung erscheinen.');
        } finally {
            fclose($server);
        }
    });

    TestRunner::test('imap adapter skips unreadable messages and continues', static function (): void {
        [$adapter, $spy, $server] = scriptedAdapter(["From: kaputt\r\n\r\n", rawMail('m2', 'noah.beispiel@example.org')]);
        $result = $adapter->fetchNewMessages(adapterConfig(), 'geheim', 0, 10);
        fclose($server);
        assertSame(1, count($result['messages']));
        assertSame(1, count($result['errors']));
        assertSame(InboundMailboxException::class, $result['errors'][0]);
        assertSame(2, $result['lastUid']);
        assertSame('noah.beispiel@example.org', $result['messages'][0]['senderAddress']);
    });
}
