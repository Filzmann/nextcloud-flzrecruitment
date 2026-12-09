<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Mail;

use OCA\FlzRecruitment\Exception\InboundMailboxException;

/**
 * Minimaler IMAP-Client über Streams ausschließlich auf Basis des öffentlichen
 * IMAP-Protokolls (RFC 3501). Benötigt keine PHP-Erweiterung. Zugangsdaten
 * werden niemals geloggt; bei Protokollfehlern wird nur die Fehlerklasse gemeldet.
 */
final class ImapConnection {
    /** @var resource|null */
    private $stream = null;
    private int $tagCounter = 0;
    private ?\Closure $streamFactory;

    /**
     * @param null|callable(string, int): resource $streamFactory nur für Tests; produktiv stream_socket_client
     */
    public function __construct(
        private string $host,
        private int $port,
        private string $security,
        private int $timeoutSeconds = 20,
        ?callable $streamFactory = null,
    ) {
        $this->streamFactory = $streamFactory === null ? null : \Closure::fromCallable($streamFactory);
    }

    /** @throws InboundMailboxException */
    public function connect(): void {
        if ($this->stream !== null) {
            return;
        }
        $remote = $this->security === 'ssl'
            ? 'ssl://' . $this->host . ':' . $this->port
            : 'tcp://' . $this->host . ':' . $this->port;
        $factory = $this->streamFactory;
        $stream = $factory !== null
            ? $factory($remote, $this->timeoutSeconds)
            : @stream_socket_client($remote, $errno, $errstr, $this->timeoutSeconds);
        if (!is_resource($stream)) {
            throw new InboundMailboxException('Die IMAP-Verbindung konnte nicht aufgebaut werden.');
        }
        stream_set_timeout($stream, $this->timeoutSeconds);
        $greeting = $this->readLine($stream);
        if ($greeting === null || !str_starts_with($greeting, '* OK')) {
            fclose($stream);
            throw new InboundMailboxException('Der IMAP-Server hat keine gültige Begrüßung gesendet.');
        }
        if ($this->security === 'starttls') {
            $this->stream = $stream;
            $this->command('STARTTLS');
            $crypto = @stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                $this->close();
                throw new InboundMailboxException('STARTTLS wurde vom IMAP-Server abgelehnt.');
            }
        }
        $this->stream = $stream;
    }

    /** @throws InboundMailboxException */
    public function login(string $username, string $password): void {
        $this->command('LOGIN ' . $this->quote($username) . ' ' . $this->quote($password));
    }

    /**
     * @return array{uidValidity: int, messages: int, uidNext: int}
     * @throws InboundMailboxException
     */
    public function select(string $mailbox = 'INBOX'): array {
        $lines = $this->command('SELECT ' . $this->quote($mailbox));
        $result = ['uidValidity' => 0, 'messages' => 0, 'uidNext' => 0];
        foreach ($lines as $line) {
            if (preg_match('/\*\s+(\d+)\s+EXISTS/i', $line, $m) === 1) {
                $result['messages'] = (int)$m[1];
            }
            if (preg_match('/UIDVALIDITY\s+(\d+)/i', $line, $m) === 1) {
                $result['uidValidity'] = (int)$m[1];
            }
            if (preg_match('/UIDNEXT\s+(\d+)/i', $line, $m) === 1) {
                $result['uidNext'] = (int)$m[1];
            }
        }
        return $result;
    }

    /**
     * @return list<int> aufsteigend sortierte UIDs
     * @throws InboundMailboxException
     */
    public function searchUids(?int $sinceUid): array {
        $criteria = $sinceUid === null || $sinceUid < 1 ? 'ALL' : 'UID ' . ($sinceUid + 1) . ':*';
        $lines = $this->command('UID SEARCH ' . $criteria);
        $uids = [];
        foreach ($lines as $line) {
            if (preg_match('/^\*\s+SEARCH\s*(.*)$/i', $line, $m) === 1) {
                foreach (preg_split('/\s+/', trim($m[1])) as $token) {
                    if (preg_match('/^\d+$/', $token) === 1) {
                        $uids[] = (int)$token;
                    }
                }
            }
        }
        sort($uids);
        return $uids;
    }

    /** @throws InboundMailboxException */
    public function fetchRaw(int $uid): string {
        $lines = $this->command('UID FETCH ' . $uid . ' (BODY.PEEK[])');
        foreach ($lines as $line) {
            if (preg_match('/^\*\s+\d+\s+FETCH/i', $line) === 1
                && preg_match('/BODY\[\]\s+\{(\d+)\}\r\n/', $line, $m, PREG_OFFSET_CAPTURE) === 1) {
                $start = $m[0][1] + strlen($m[0][0]);
                return substr($line, $start, (int)$m[1][0]);
            }
        }
        throw new InboundMailboxException('Die Nachricht konnte nicht gelesen werden.');
    }

    public function logout(): void {
        try {
            if ($this->stream !== null) {
                $this->command('LOGOUT');
            }
        } catch (\Throwable) {
            // Beim Beenden sind Protokollfehler irrelevant.
        } finally {
            $this->close();
        }
    }

    public function close(): void {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }

    /**
     * Sendet einen Befehl und liefert alle Antwortzeilen inklusive aufgelöster Literale.
     *
     * @return list<string>
     * @throws InboundMailboxException
     */
    private function command(string $command): array {
        $stream = $this->stream;
        if (!is_resource($stream)) {
            throw new InboundMailboxException('Die IMAP-Verbindung ist nicht geöffnet.');
        }
        $tag = 'a' . (++$this->tagCounter);
        if (@fwrite($stream, $tag . ' ' . $command . "\r\n") === false) {
            throw new InboundMailboxException('Die IMAP-Verbindung wurde unterbrochen.');
        }
        $lines = [];
        while (true) {
            $line = $this->readLine($stream);
            if ($line === null) {
                throw new InboundMailboxException('Die IMAP-Antwort wurde unterbrochen.');
            }
            $lines[] = $line;
            if (str_starts_with($line, $tag . ' ')) {
                if (str_starts_with($line, $tag . ' OK')) {
                    return $lines;
                }
                throw new InboundMailboxException('Der IMAP-Befehl wurde abgelehnt.');
            }
        }
    }

    /** Liest eine Antwortzeile; ein trailing {n} wird als Literal inline aufgelöst. */
    private function readLine($stream): ?string {
        $line = @fgets($stream);
        if ($line === false) {
            return null;
        }
        if (preg_match('/\{(\d+)\}\r\n$/', $line, $m) === 1) {
            $literal = $this->readBytes($stream, (int)$m[1]);
            $rest = @fgets($stream);
            return $line . $literal . ($rest === false ? '' : $rest);
        }
        return $line;
    }

    /** @param resource $stream */
    private function readBytes($stream, int $length): string {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = @fread($stream, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($stream);
                if (($meta['timed_out'] ?? false) || feof($stream)) {
                    break;
                }
                continue;
            }
            $buffer .= $chunk;
        }
        return $buffer;
    }

    private function quote(string $value): string {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }
}
