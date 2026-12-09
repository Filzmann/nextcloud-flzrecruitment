<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Mail;

use DateTimeImmutable;
use OCA\FlzRecruitment\Exception\InboundMailboxException;

/**
 * Zerlegt eine rohe RFC-822-Nachricht in das Importformat des MailInboxService.
 * Reiner Parser ohne Netzwerkzugriff; Größen- und PDF-Grenzen werden downstream
 * durch den validierenden MailInboxService durchgesetzt.
 */
final class MimeMailParser {
    private const MAX_RAW_BYTES = 12 * 1024 * 1024;

    /**
     * @return array{externalMessageId: ?string, senderAddress: string, senderName: string, recipients: list<string>, subject: string, receivedAt: string, bodyText: string, attachments: list<array<string,mixed>>}
     * @throws InboundMailboxException wenn die Nachricht nicht lesbar ist
     */
    public function parse(string $raw, DateTimeImmutable $fallbackReceivedAt): array {
        if ($raw === '' || strlen($raw) > self::MAX_RAW_BYTES) {
            throw new InboundMailboxException('Die Nachricht ist leer oder zu groß.');
        }
        [$headerBlock, $body] = $this->splitMessage($raw);
        $headers = $this->parseHeaders($headerBlock);

        $sender = $this->parseAddress((string)($headers['from'] ?? ''));
        if ($sender === null) {
            throw new InboundMailboxException('Die Absenderadresse ist nicht lesbar.');
        }
        [$senderAddress, $senderName] = $sender;
        $recipients = $this->parseAddressList((string)($headers['to'] ?? '') . ',' . (string)($headers['cc'] ?? ''));
        $subject = $this->decodeWords((string)($headers['subject'] ?? ''));
        $receivedAt = $this->parseDate((string)($headers['date'] ?? ''), $fallbackReceivedAt);
        $messageId = trim((string)($headers['message-id'] ?? ''));

        $contentType = $this->parseContentType((string)($headers['content-type'] ?? 'text/plain'));
        if (str_starts_with(strtolower($contentType['type']), 'multipart/') && $contentType['params']['boundary'] !== '') {
            [$bodyText, $attachments] = $this->parseMultipart($body, $contentType['params']['boundary']);
        } elseif (strtolower($contentType['type']) === 'application/pdf' || str_ends_with(strtolower((string)($contentType['params']['name'] ?? '')), '.pdf')) {
            $bodyText = '';
            $attachments = [$this->buildAttachment($contentType, $this->decodeBody($body, (string)($headers['content-transfer-encoding'] ?? '')), (string)($contentType['params']['name'] ?? ''))];
        } else {
            $bodyText = $this->toUtf8($this->decodeBody($body, (string)($headers['content-transfer-encoding'] ?? '')), $contentType['params']['charset'] ?? 'utf-8');
            $attachments = [];
        }

        return [
            'externalMessageId' => $messageId === '' ? null : $messageId,
            'senderAddress' => $senderAddress,
            'senderName' => $senderName,
            'recipients' => $recipients,
            'subject' => $subject,
            'receivedAt' => $receivedAt->format(DATE_ATOM),
            'bodyText' => rtrim(str_replace(["\r\n", "\r"], "\n", $bodyText), "\n"),
            'attachments' => $attachments,
        ];
    }

    /** @return array{0:string,1:string} header block, body */
    private function splitMessage(string $raw): array {
        $normalized = str_replace("\r\n", "\n", $raw);
        $pos = strpos($normalized, "\n\n");
        if ($pos === false) {
            return [$normalized, ''];
        }
        return [substr($normalized, 0, $pos), substr($normalized, $pos + 2)];
    }

    /** @return array<string,string> lowercase header name => unfolded value */
    private function parseHeaders(string $headerBlock): array {
        $headers = [];
        $current = null;
        foreach (explode("\n", $headerBlock) as $line) {
            if ($line === '') {
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $current !== null) {
                $headers[$current] .= ' ' . trim($line);
                continue;
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $current = strtolower(trim(substr($line, 0, $colon)));
            $headers[$current] = trim(substr($line, $colon + 1));
        }
        return $headers;
    }

    /** @return array{type:string, params:array<string,string>} */
    private function parseContentType(string $value): array {
        $parts = array_map('trim', explode(';', $value));
        $type = strtolower(array_shift($parts) ?? 'text/plain');
        $params = [];
        foreach ($parts as $part) {
            $eq = strpos($part, '=');
            if ($eq === false) {
                continue;
            }
            $params[strtolower(trim(substr($part, 0, $eq)))] = trim(trim(substr($part, $eq + 1)), "\"'");
        }
        return ['type' => $type, 'params' => $params];
    }

    /** @return array{0:string,1:string}|null address, display name */
    private function parseAddress(string $value): ?array {
        $value = $this->decodeWords(trim($value));
        if (preg_match('/<([^<>]+)>/', $value, $match) === 1) {
            $address = trim($match[1]);
            $name = trim(preg_replace('/<[^<>]+>/', '', $value) ?? '', " \t\"");
        } else {
            $address = trim($value);
            $name = '';
        }
        $address = strtolower($address);
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return [$address, $name];
    }

    /** @return list<string> */
    private function parseAddressList(string $value): array {
        $addresses = [];
        foreach (explode(',', $value) as $part) {
            if (preg_match('/<([^<>]+)>/', $part, $match) === 1) {
                $candidate = $match[1];
            } else {
                $candidate = trim($part);
            }
            $candidate = strtolower(trim($candidate));
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                $addresses[$candidate] = true;
            }
        }
        return array_keys($addresses);
    }

    private function parseDate(string $value, DateTimeImmutable $fallback): DateTimeImmutable {
        $timestamp = strtotime(trim($value));
        if ($timestamp === false) {
            return $fallback;
        }
        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Europe/Berlin'));
    }

    /** @return array{0:string,1:list<array<string,mixed>>} */
    private function parseMultipart(string $body, string $boundary): array {
        $bodyText = '';
        $attachments = [];
        $segments = explode('--' . $boundary, $body);
        array_shift($segments);
        foreach ($segments as $segment) {
            $segment = trim($segment, "\n");
            if ($segment === '' || str_starts_with($segment, '--')) {
                continue;
            }
            [$partHeaderBlock, $partBody] = $this->splitMessage($segment);
            $partHeaders = $this->parseHeaders($partHeaderBlock);
            $partType = $this->parseContentType((string)($partHeaders['content-type'] ?? 'text/plain'));
            $disposition = strtolower((string)($partHeaders['content-disposition'] ?? ''));
            $filename = $this->decodeWords((string)($partType['params']['name'] ?? ''));
            if (str_contains($disposition, 'filename=')) {
                $filename = $this->decodeWords($this->dispositionFilename((string)$partHeaders['content-disposition']));
            }
            $decoded = $this->decodeBody($partBody, (string)($partHeaders['content-transfer-encoding'] ?? ''));
            $isPdf = $partType['type'] === 'application/pdf' || str_ends_with(strtolower($filename), '.pdf');
            if ($isPdf && !str_starts_with($disposition, 'inline')) {
                $attachments[] = $this->buildAttachment($partType, $decoded, $filename);
            } elseif ($partType['type'] === 'text/plain' && !str_starts_with($disposition, 'attachment') && $bodyText === '') {
                $bodyText = $this->toUtf8($decoded, $partType['params']['charset'] ?? 'utf-8');
            }
        }
        return [$bodyText, $attachments];
    }

    /** @param array{type:string, params:array<string,string>} $contentType */
    private function buildAttachment(array $contentType, string $content, string $filename = ''): array {
        return [
            'originalName' => $filename !== '' ? $filename : 'Anhang.pdf',
            'mimeType' => 'application/pdf',
            'content' => $content,
            'extractedText' => '',
        ];
    }

    private function dispositionFilename(string $disposition): string {
        if (preg_match('/filename\*?=(?:"([^"]*)"|([^;\s]+))/i', $disposition, $match) === 1) {
            return ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
        }
        return '';
    }

    private function decodeBody(string $body, string $encoding): string {
        $encoding = strtolower(trim($encoding));
        if ($encoding === 'base64') {
            $decoded = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);
            if ($decoded === false) {
                throw new InboundMailboxException('Base64-Inhalt ist beschädigt.');
            }
            return $decoded;
        }
        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode($body);
        }
        return $body;
    }

    private function decodeWords(string $value): string {
        $decoded = preg_replace_callback('/=\?([^?\s]+)\?([bBqQ])\?([^?]*)\?=/', function (array $match): string {
            $text = strtoupper($match[2]) === 'B'
                ? base64_decode($match[3], true)
                : quoted_printable_decode(str_replace('_', ' ', $match[3]));
            if ($text === false) {
                return $match[0];
            }
            return $this->toUtf8($text, strtoupper($match[1]));
        }, $value);
        return $decoded ?? $value;
    }

    private function toUtf8(string $text, string $charset): string {
        $charset = strtoupper(trim($charset));
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'US-ASCII') {
            return $text;
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'UTF-8', $charset);
        }
        if (function_exists('iconv')) {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $text);
            if (is_string($converted)) {
                return $converted;
            }
        }
        return $text;
    }
}
