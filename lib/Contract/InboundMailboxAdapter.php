<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Contract;

/**
 * Öffentlicher Empfangsadapter-Vertrag für reale Bewerbungspostfächer.
 * Implementierungen dürfen ausschließlich öffentliche Protokollschnittstellen
 * (IMAP) verwenden und niemals Tabellen anderer Apps lesen. Zugangsdaten
 * verlassen den Adapter nicht; normalisierte Nachrichten werden an den
 * validierenden MailInboxService übergeben.
 */
interface InboundMailboxAdapter {
    /**
     * Prüft eine Postfachverbindung lesend (Login + INBOX-Select) ohne etwas zu speichern.
     *
     * @param array<string,mixed> $config validierte Postfachkonfiguration ohne Passwort
     * @throws \OCA\FlzRecruitment\Exception\InboundMailboxException bei Fehlschlag
     */
    public function testConnection(array $config, string $password): void;

    /**
     * Ruft neue Nachrichten eines Postfachs ab.
     *
     * @param array<string,mixed> $config validierte Postfachkonfiguration ohne Passwort
     * @param ?int $sinceUid nur UIDs größer als dieser Wert; null für vollständige Abfrage (Duplikate werden fachlich gefiltert)
     * @param int $maxMessages harte Obergrenze je Abruf
     * @return array{messages: list<array<string,mixed>>, lastUid: int, uidValidity: int, errors: list<string>}
     *         messages liegen im Importformat des MailInboxService vor; errors enthält ausschließlich
     *         technische Fehlerkennungen ohne Mailinhalte oder Zugangsdaten
     * @throws \OCA\FlzRecruitment\Exception\InboundMailboxException bei Protokollfehlern
     */
    public function fetchNewMessages(array $config, string $password, ?int $sinceUid, int $maxMessages = 25): array;
}
