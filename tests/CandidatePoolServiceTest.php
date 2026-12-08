<?php

declare(strict_types=1);

use OCA\FlzRecruitment\Contract\CandidatePoolStore;
use OCA\FlzRecruitment\Exception\ValidationException;
use OCA\FlzRecruitment\Service\CandidatePoolService;
use RecruitmentTests\TestRunner;

use function RecruitmentTests\assertSame;
use function RecruitmentTests\assertThrows;

final class CandidatePoolMemoryStore implements CandidatePoolStore {
    public array $entries = [];
    public array $events = [];
    public array $matches = [];
    public array $context = [
        'application' => ['id' => 7, 'status' => 'rejected', 'personId' => 3, 'desiredWeeklyHours' => 20.0, 'desiredWeeklyHoursMax' => 30.0],
        'job' => ['professionCategory' => 'assistance'],
    ];
    public function candidatePoolApplicationContext(int $applicationId): array { return $this->context; }
    public function candidatePoolEntryForApplication(int $applicationId): ?array { foreach ($this->entries as $entry) if ($entry['sourceApplicationId'] === $applicationId) return $entry; return null; }
    public function createCandidatePoolEntry(array $entry): array { $entry['id'] = count($this->entries) + 1; $entry['version'] = 1; return $this->entries[$entry['id']] = $entry; }
    public function candidatePoolEntry(int $id): array { if (!isset($this->entries[$id])) throw new \OutOfBoundsException('not found'); return $this->entries[$id]; }
    public function deleteCandidatePoolEntry(int $id): void { unset($this->entries[$id]); $this->matches = array_values(array_filter($this->matches, static fn(array $m): bool => (int)$m['entryId'] !== $id)); $this->events = array_values(array_filter($this->events, static fn(array $e): bool => (int)$e['entryId'] !== $id)); }
    public function updateCandidatePoolEntry(int $id, string $fromStatus, array $changes): array { if ($this->entries[$id]['status'] !== $fromStatus) throw new RuntimeException('conflict'); return $this->entries[$id] = array_replace($this->entries[$id], $changes, ['version' => $this->entries[$id]['version'] + 1]); }
    public function appendCandidatePoolConsent(array $event): void { $this->events[] = $event; }
    public function candidatePoolEntries(): array { return array_values($this->entries); }
    public function activeCandidatePoolEntries(): array { return array_values(array_filter($this->entries, static fn(array $e): bool => $e['status'] === 'active')); }
    public function activeCandidatePoolJobs(): array { return []; }
    public function candidatePoolMatch(int $entryId, int $jobId): ?array { return null; }
    public function createCandidatePoolMatch(array $match): void { $this->matches[] = $match; }
}

TestRunner::test('candidate pool is opt-in and only requested for completed unsuccessful applications', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    assertThrows(fn() => $service->request($store, 7, ['enabled' => false, 'noticeVersion' => ''], 'hr', new DateTimeImmutable('2026-08-15')), ValidationException::class);
    assertSame([], $store->entries);
    $entry = $service->request($store, 7, ['enabled' => true, 'noticeVersion' => '2026-08'], 'hr', new DateTimeImmutable('2026-08-15'));
    assertSame('requested', $entry['status']);
    assertSame(null, $entry['expiresAt']);
});

TestRunner::test('explicit evidence activates a minimized pool profile and withdrawal deletes it completely', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 30];
    $requested = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    $active = $service->grant($store, $requested['id'], 'email_reply', 'msg-2026-0815-7', '2026-08', ['west'], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    assertSame('active', $active['status']);
    assertSame('2027-08-16 00:00:00', $active['expiresAt']);
    assertSame(['west'], $active['areaKeys']);
    assertSame(false, array_key_exists('interviews', $active));
    assertSame('withdrawn', $service->withdraw($store, $active['id'], 'hr', new DateTimeImmutable('2026-09-01'))['status']);
    assertSame([], $store->candidatePoolEntries(), 'Widerruf löscht den Eintrag vollständig.');
    assertSame([], $store->events, 'Widerruf löscht den Einwilligungsnachweis vollständig.');
});

TestRunner::test('consent version and evidence are mandatory and expiry is idempotent', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 30];
    $entry = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    assertThrows(fn() => $service->grant($store, $entry['id'], 'email_reply', '', '2026-08', [], 'hr', new DateTimeImmutable('2026-08-16'), $settings), ValidationException::class);
    assertThrows(fn() => $service->grant($store, $entry['id'], 'email_reply', 'msg-1', 'old', [], 'hr', new DateTimeImmutable('2026-08-16'), $settings), ValidationException::class);
    $service->grant($store, $entry['id'], 'email_reply', 'msg-1', '2026-08', [], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    assertSame(1, $service->expireDue($store, new DateTimeImmutable('2027-08-17')));
    assertSame(0, $service->expireDue($store, new DateTimeImmutable('2027-08-17')));
});

TestRunner::test('expiry reminder is created once inside the configured window', static function (): void {
    $store = new CandidatePoolMemoryStore(); $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 30];
    $entry = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    $service->grant($store, $entry['id'], 'email_reply', 'msg-1', '2026-08', [], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    assertSame(0, $service->markRemindersDue($store, new DateTimeImmutable('2027-07-15'), 30));
    assertSame(1, $service->markRemindersDue($store, new DateTimeImmutable('2027-07-17'), 30));
    assertSame(0, $service->markRemindersDue($store, new DateTimeImmutable('2027-07-18'), 30));
});

TestRunner::test('withdrawal deletes pool entry, matches and consent evidence completely', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 30];
    $requested = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    $active = $service->grant($store, $requested['id'], 'email_reply', 'msg-9', '2026-08', ['west'], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    $store->createCandidatePoolMatch(['entryId' => $active['id'], 'jobId' => 42, 'state' => 'suggested', 'reasonsJson' => '{}', 'createdAt' => '2026-08-17 00:00:00']);
    assertSame(2, count($store->events)); // requested + granted
    $result = $service->withdraw($store, $active['id'], 'hr', new DateTimeImmutable('2026-09-01'));
    assertSame('withdrawn', $result['status']);
    assertSame([], $store->candidatePoolEntries(), 'Widerruf muss den Pooleintrag vollstaendig loeschen.');
    assertSame([], $store->matches, 'Widerruf muss Matches vollstaendig loeschen.');
    assertSame([], $store->events, 'Widerruf muss den personenbezogenen Einwilligungsnachweis vollstaendig loeschen.');
    assertThrows(fn() => $service->withdraw($store, $active['id'], 'hr', new DateTimeImmutable('2026-09-02')), ValidationException::class);
});

TestRunner::test('expiry enters a ten-day lock without matching and full deletion happens only after the lock', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 14];
    $requested = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    $active = $service->grant($store, $requested['id'], 'email_reply', 'msg-1', '2026-08', ['west'], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    assertSame('2027-08-16 00:00:00', $active['expiresAt']);
    // Ablauf -> Sperrphase (Status 'expired'), Eintrag bleibt, ist aber nicht mehr aktiv/matchbar
    assertSame(1, $service->expireDue($store, new DateTimeImmutable('2027-08-17')));
    $expired = $store->candidatePoolEntry($active['id']);
    assertSame('expired', $expired['status']);
    assertSame([], $store->activeCandidatePoolEntries(), 'Abgelaufene Eintraege duerfen nicht mehr matchbar sein.');
    // Erneuerung waehrend der Sperrphase ist zulaessig und reaktiviert
    $renewed = $service->grant($store, $active['id'], 'self_service', 'portal-2027-08-20', '2026-08', ['west'], 'hr', new DateTimeImmutable('2027-08-20'), $settings);
    assertSame('active', $renewed['status']);
    assertSame('2028-08-20 00:00:00', $renewed['expiresAt']);
    // Endloeschung erst nach Ablauf + 10 Tage Sperrfrist
    $service->expireDue($store, new DateTimeImmutable('2028-08-21'));
    assertSame(0, $service->deleteLockedExpiredEntries($store, new DateTimeImmutable('2028-08-29')), 'Innerhalb der 10-Tage-Sperrfrist darf nicht geloescht werden.');
    assertSame(1, $service->deleteLockedExpiredEntries($store, new DateTimeImmutable('2028-08-30')), 'Nach Ablauf der Sperrfrist (expiresAt + 10 Tage) muss vollstaendig geloescht werden.');
    assertSame([], $store->candidatePoolEntries());
    assertSame([], $store->events);
});

TestRunner::test('changing the consent months recalculates expiry of existing active entries from the original consent date', static function (): void {
    $store = new CandidatePoolMemoryStore();
    $service = new CandidatePoolService();
    $settings = ['enabled' => true, 'noticeVersion' => '2026-08', 'consentMonths' => 12, 'reminderDays' => 14];
    $requested = $service->request($store, 7, $settings, 'hr', new DateTimeImmutable('2026-08-15'));
    $active = $service->grant($store, $requested['id'], 'email_reply', 'msg-1', '2026-08', ['west'], 'hr', new DateTimeImmutable('2026-08-16'), $settings);
    assertSame('2027-08-16 00:00:00', $active['expiresAt']);
    $changed = $service->recalculateActiveExpiries($store, ['consentMonths' => 6], new DateTimeImmutable('2026-12-01'));
    assertSame(1, $changed);
    assertSame('2027-02-16 00:00:00', $store->candidatePoolEntry($active['id'])['expiresAt'], 'Neuberechnung muss vom urspruenglichen Einwilligungszeitpunkt ausgehen.');
    assertSame(0, $service->recalculateActiveExpiries($store, ['consentMonths' => 6], new DateTimeImmutable('2026-12-02')), 'Idempotent: keine erneute Aenderung.');
});
