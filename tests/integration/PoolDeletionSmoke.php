<?php

declare(strict_types=1);

if (!defined('OC_CONSOLE')) define('OC_CONSOLE', true);
require dirname(__DIR__, 4) . '/lib/base.php';

use OCA\FlzRecruitment\Exception\ConflictException;
use OCA\FlzRecruitment\Repository\RecruitmentRepository;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;

/**
 * Reale DDEV-Persistenzprüfung (MariaDB): deleteCandidatePoolEntry löscht Eintrag,
 * Matches und Einwilligungsnachweise transaktional; fehlende ID -> ConflictException.
 * Synthetische Daten, vollständige Bereinigung am Ende.
 */

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$db = Server::get(IDBConnection::class);
$repo = Server::get(RecruitmentRepository::class);
$suffix = 'pool-smoke-' . date('His');

$count = static function (string $table, string $column, int $id) use ($db): int {
    $qb = $db->getQueryBuilder();
    return (int)$qb->select($qb->func()->count('*'))->from($table)
        ->where($qb->expr()->eq($column, $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
        ->executeQuery()->fetchOne();
};
$delete = static function (string $table, string $column, int $id) use ($db): void {
    $qb = $db->getQueryBuilder();
    $qb->delete($table)->where($qb->expr()->eq($column, $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
};

$jobId = $repo->createJob([
    'internalTitle' => 'Smoke-' . $suffix, 'publicTitle' => 'Smoke-' . $suffix, 'active' => true,
    'responsibleUsers' => [], 'responsibleGroups' => [], 'assignmentKey' => '',
    'professionCategory' => 'assistance', 'contractTerm' => '', 'payGrade' => '',
    'advertisedWeeklyHours' => 20.0, 'fullTimeWeeklyHours' => 40.0, 'vacationDays' => 30, 'workLocation' => 'Potsdam',
]);
$personId = $repo->createPerson(['givenName' => 'Pool', 'familyName' => $suffix, 'email' => $suffix . '@example.invalid', 'phone' => '']);
$applicationId = $repo->createApplication([
    'personId' => $personId, 'jobId' => $jobId, 'source' => 'manual', 'receivedOn' => '2026-08-15',
    'assigneeUid' => 'admin', 'desiredWeeklyHours' => 20.0, 'desiredWeeklyHoursMax' => 30.0,
]);

try {
    $entry = $repo->createCandidatePoolEntry([
        'personId' => $personId, 'sourceApplicationId' => $applicationId, 'status' => 'active',
        'professionCategory' => 'assistance', 'desiredWeeklyHours' => 20.0, 'desiredWeeklyHoursMax' => 30.0,
        'areaKeys' => ['west'], 'consentNoticeVersion' => '2026-08', 'requestedAt' => '2026-08-15 10:00:00',
        'actorUid' => 'admin',
    ]);
    $repo->appendCandidatePoolConsent(['entryId' => $entry['id'], 'action' => 'granted', 'noticeVersion' => '2026-08', 'evidenceType' => 'email_reply', 'evidenceReference' => 'msg-' . $suffix, 'actorUid' => 'admin', 'occurredAt' => '2026-08-16 10:00:00', 'validUntil' => '2027-08-16 00:00:00']);
    $repo->createCandidatePoolMatch(['entryId' => $entry['id'], 'jobId' => $jobId, 'state' => 'suggested', 'reasons' => ['region']]);
    $assert($count('flz_recruitment_pool_entries', 'id', $entry['id']) === 1, 'Eintrag fehlt nach Anlage.');
    $assert($count('flz_recruitment_pool_consents', 'entry_id', $entry['id']) === 1, 'Consent fehlt nach Anlage.');
    $assert($count('flz_recruitment_pool_matches', 'entry_id', $entry['id']) === 1, 'Match fehlt nach Anlage.');

    $repo->deleteCandidatePoolEntry($entry['id']);
    $assert($count('flz_recruitment_pool_entries', 'id', $entry['id']) === 0, 'Eintrag wurde nicht geloescht.');
    $assert($count('flz_recruitment_pool_consents', 'entry_id', $entry['id']) === 0, 'Einwilligungsnachweis wurde nicht geloescht.');
    $assert($count('flz_recruitment_pool_matches', 'entry_id', $entry['id']) === 0, 'Matches wurden nicht geloescht.');

    $thrown = false;
    try { $repo->deleteCandidatePoolEntry($entry['id']); } catch (ConflictException) { $thrown = true; }
    $assert($thrown, 'Doppeltes Loeschen muss ConflictException werfen.');

    fwrite(STDOUT, "PoolDeletionSmoke: OK\n");
} finally {
    $delete('flz_recruitment_applications', 'id', $applicationId);
    $delete('flz_recruitment_people', 'id', $personId);
    $delete('flz_recruitment_jobs', 'id', $jobId);
}
