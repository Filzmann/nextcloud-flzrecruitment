<?php

declare(strict_types=1);

namespace {
    use OCA\FlzRecruitment\Exception\InboundMailboxException;
    use OCA\FlzRecruitment\Mail\MimeMailParser;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;
    use function RecruitmentTests\assertThrows;
    use function RecruitmentTests\assertTrue;

    $pdf = "%PDF-1.4\n% synthetisch\n%%EOF\n";
    $pdfBase64 = chunk_split(base64_encode($pdf));

    $rawMultipart = "From: =?UTF-8?B?TWFyYSBNdXN0ZXI=?= <mara.muster@example.org>\r\n"
        . "To: bewerbung@example.org, Recruiting Team <team@example.org>\r\n"
        . "Cc: cc@example.org\r\n"
        . "Subject: =?UTF-8?Q?Bewerbung_als_Assistenz?= recr\r\n"
        . "Date: Sun, 02 Aug 2026 09:15:00 +0200\r\n"
        . "Message-ID: <demo-1@example.org>\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: multipart/mixed; boundary=\"abc123\"\r\n"
        . "\r\n"
        . "--abc123\r\n"
        . "Content-Type: text/plain; charset=utf-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n"
        . "\r\n"
        . "Name: Mara Muster\r\nIch bewerbe mich als Assistenz.\r\n"
        . "--abc123\r\n"
        . "Content-Type: application/pdf; name=\"Lebenslauf.pdf\"\r\n"
        . "Content-Disposition: attachment; filename=\"Lebenslauf.pdf\"\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "\r\n"
        . $pdfBase64
        . "--abc123--\r\n";

    TestRunner::test('multipart mail is normalized into the inbox import shape', static function () use ($rawMultipart, $pdf): void {
        $parser = new MimeMailParser();
        $parsed = $parser->parse($rawMultipart, new DateTimeImmutable('2026-08-03T00:00:00+02:00'));
        assertSame('<demo-1@example.org>', $parsed['externalMessageId']);
        assertSame('mara.muster@example.org', $parsed['senderAddress']);
        assertSame('Mara Muster', $parsed['senderName']);
        assertSame(['bewerbung@example.org', 'team@example.org', 'cc@example.org'], $parsed['recipients']);
        assertSame('Bewerbung als Assistenz recr', $parsed['subject']);
        assertSame('2026-08-02T09:15:00+02:00', $parsed['receivedAt']);
        assertSame("Name: Mara Muster\nIch bewerbe mich als Assistenz.", $parsed['bodyText']);
        assertSame(1, count($parsed['attachments']));
        assertSame('Lebenslauf.pdf', $parsed['attachments'][0]['originalName']);
        assertSame('application/pdf', $parsed['attachments'][0]['mimeType']);
        assertSame($pdf, $parsed['attachments'][0]['content']);
    });

    TestRunner::test('plain single-part mail and missing date fall back safely', static function (): void {
        $parser = new MimeMailParser();
        $raw = "From: noah.beispiel@example.org\r\nTo: bewerbung@example.org\r\nSubject: Interesse\r\n"
            . "Content-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: 7bit\r\n\r\nGuten Tag,\r\nich interessiere mich.\r\n";
        $parsed = $parser->parse($raw, new DateTimeImmutable('2026-08-03T10:00:00+02:00'));
        assertSame('noah.beispiel@example.org', $parsed['senderAddress']);
        assertSame('', $parsed['senderName']);
        assertSame(null, $parsed['externalMessageId']);
        assertSame('2026-08-03T10:00:00+02:00', $parsed['receivedAt']);
        assertSame("Guten Tag,\nich interessiere mich.", $parsed['bodyText']);
        assertSame([], $parsed['attachments']);
    });

    TestRunner::test('a whole-message pdf becomes an attachment and unreadable senders are rejected', static function () use ($pdf): void {
        $parser = new MimeMailParser();
        $raw = "From: jemand@example.org\r\nTo: bewerbung@example.org\r\nSubject: Unterlagen\r\nDate: Tue, 04 Aug 2026 08:00:00 +0200\r\n"
            . "Content-Type: application/pdf; name=\"Bewerbung.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($pdf));
        $parsed = $parser->parse($raw, new DateTimeImmutable('2026-08-05T00:00:00+02:00'));
        assertSame('', $parsed['bodyText']);
        assertSame(1, count($parsed['attachments']));
        assertSame('Bewerbung.pdf', $parsed['attachments'][0]['originalName']);
        assertSame($pdf, $parsed['attachments'][0]['content']);

        assertThrows(static fn () => $parser->parse("From: keine-adresse\r\n\r\nText", new DateTimeImmutable()), InboundMailboxException::class);
        assertThrows(static fn () => $parser->parse('', new DateTimeImmutable()), InboundMailboxException::class);
        assertTrue(true);
    });
}
