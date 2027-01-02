<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Service;

use OCA\FlzRecruitment\AppInfo\Application;
use OCA\FlzRecruitment\Exception\ConflictException;
use OCA\FlzRecruitment\Exception\ValidationException;
use OCA\FlzRecruitment\Organization\OrganizationSnapshotService;
use OCP\IAppConfig;
use OCP\IUserManager;

/** Persistiert delegierte Fähigkeiten versioniert in der app-eigenen Nextcloud-Konfiguration. */
final class RecruitmentPermissionSettingsService {
    private const KEY = 'permission_settings';

    public function __construct(
        private IAppConfig $config,
        private IUserManager $users,
        private OrganizationSnapshotService $organization,
    ) {}

    /** @return list<string> Alle in der Berechtigungsmatrix persistiert verwendeten Rollenschlüssel, sortiert. */
    public function allUsedRoleKeys(): array {
        $keys = [];
        foreach ($this->settings()['roleCapabilities'] as $roleKeys) {
            foreach ($roleKeys as $roleKey) {
                $keys[$roleKey] = true;
            }
        }
        $list = array_keys($keys);
        sort($list, SORT_STRING);
        return $list;
    }

    /** @return array{version: int, revision: int, valid: bool, roleCapabilities: array<string,list<string>>, representatives: list<array<string, mixed>>} */
    public function settings(): array {
        $raw = $this->config->getValueString(Application::APP_ID, self::KEY, '');
        if ($raw === '') {
            return $this->defaults();
        }
        try {
            $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || ($decoded['version'] ?? null) !== 2 || !is_array($decoded['representatives'] ?? null) || !is_array($decoded['roleCapabilities'] ?? null)) {
                throw new ValidationException('Die Berechtigungskonfiguration ist ungültig.');
            }
            return [
                'version' => 2,
                'revision' => max(0, (int)($decoded['revision'] ?? 0)),
                'valid' => true,
                'roleCapabilities' => $this->roleCapabilities($decoded['roleCapabilities'], null),
                'representatives' => $this->representatives($decoded['representatives'], null),
            ];
        } catch (\Throwable) {
            return $this->deniedSettings();
        }
    }

    /** @param list<array<string, mixed>> $representatives
     *  @param list<string> $validAreaKeys
     *  @return array<string, mixed>
     */
    public function saveRepresentatives(array $representatives, int $expectedRevision, string $actorUid, array $validAreaKeys): array {
        $current = $this->settings();
        $this->assertRevision($current, $expectedRevision);
        $current['representatives'] = $this->representatives($representatives, $validAreaKeys);
        return $this->persist($current, $actorUid);
    }

    /**
     * Schreibzugriff der Berechtigungsmatrix (right-change): bildet die Gruppe auf ihre
     * Organigrammrolle ab und schreibt ausschließlich die native roleCapabilities-Liste.
     * Die DPO-Prüfung liegt serverseitig in der Matrix.
     *
     * @return array{before:list<string>,after:list<string>} Rollen-Schlüssel vorher/nachher
     */
    public function setGroupAssigned(string $capability, string $groupId, bool $grant): array {
        if (!in_array($capability, RecruitmentPermissionPolicy::ACTION_CAPABILITIES, true)) {
            throw new ValidationException('Unbekanntes Recruiting-Recht.');
        }
        $snapshot = $this->organization->snapshot();
        if (!$snapshot->isValid()) {
            throw new ValidationException('Das Organigramm ist nicht verfügbar. Die Berechtigungsmatrix wurde nicht geändert.');
        }
        $roleKey = null;
        foreach ($snapshot->roleKeys() as $key) {
            if ($snapshot->roleGroupId($key) === $groupId) {
                $roleKey = $key;
                break;
            }
        }
        if ($roleKey === null) {
            throw new ValidationException('Die Gruppe ist keiner zuweisbaren Organigrammrolle zugeordnet.');
        }
        $current = $this->settings();
        $before = array_values($current['roleCapabilities'][$capability] ?? []);
        $set = array_fill_keys($before, true);
        if ($grant) {
            $set[$roleKey] = true;
        } else {
            unset($set[$roleKey]);
        }
        $current['roleCapabilities'][$capability] = array_keys($set);
        $current['roleCapabilities'] = $this->roleCapabilities($current['roleCapabilities'], $snapshot->roleKeys());
        $after = $this->persist($current, 'permission-matrix')['roleCapabilities'][$capability];
        return ['before' => $before, 'after' => array_values($after)];
    }

    /** @param array<string,mixed> $roleCapabilities
     *  @return array<string,mixed>
     */
    public function saveRoleCapabilities(array $roleCapabilities, int $expectedRevision, string $actorUid): array {
        $current = $this->settings();
        $this->assertRevision($current, $expectedRevision);
        $snapshot = $this->organization->snapshot();
        if (!$snapshot->isValid()) {
            throw new ValidationException('Das Organigramm ist nicht verfügbar. Die Berechtigungsmatrix wurde nicht geändert.');
        }
        $current['roleCapabilities'] = $this->roleCapabilities($roleCapabilities, $snapshot->roleKeys());
        return $this->persist($current, $actorUid);
    }

    /** @param array<string, mixed> $current */
    private function assertRevision(array $current, int $expectedRevision): void {
        if ($expectedRevision !== $current['revision']) {
            throw new ConflictException('Die Berechtigungskonfiguration wurde zwischenzeitlich geändert.');
        }
    }

    /** @param array<string, mixed> $settings
     *  @return array<string, mixed>
     */
    private function persist(array $settings, string $actorUid): array {
        $settings['version'] = 2;
        $settings['revision'] = (int)$settings['revision'] + 1;
        $settings['valid'] = true;
        $this->config->setValueString(
            Application::APP_ID,
            self::KEY,
            json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
        return $settings;
    }

    /** @param list<array<string, mixed>> $items
     *  @param list<string>|null $validAreaKeys
     *  @return list<array<string, mixed>>
     */
    private function representatives(array $items, ?array $validAreaKeys): array {
        $result = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new ValidationException('Eine Vertretungsfreigabe ist ungültig.');
            }
            $uid = $this->identifier($item['uid'] ?? '');
            if ($validAreaKeys !== null && !$this->users->userExists($uid)) {
                throw new ValidationException('Die ausgewählte Vertretungskraft existiert nicht in Nextcloud.');
            }
            if (isset($seen[$uid])) {
                throw new ValidationException('Eine Vertretungskraft ist doppelt konfiguriert.');
            }
            $seen[$uid] = true;
            $requestedCapabilities = array_values(array_unique(array_map('strval', is_array($item['capabilities'] ?? null) ? $item['capabilities'] : [])));
            if (array_diff($requestedCapabilities, RecruitmentPermissionPolicy::DELEGATABLE_CAPABILITIES) !== []) {
                throw new ValidationException('Eine nicht delegierbare Fähigkeit wurde angefordert.');
            }
            $capabilities = array_values(array_filter(
                RecruitmentPermissionPolicy::DELEGATABLE_CAPABILITIES,
                static fn(string $capability): bool => in_array($capability, $requestedCapabilities, true),
            ));
            if ($capabilities === []) {
                throw new ValidationException('Eine Vertretungskraft benötigt mindestens eine Fähigkeit.');
            }
            $all = ($item['all'] ?? false) === true;
            if (in_array(RecruitmentPermissionPolicy::MANAGE_CATALOG, $capabilities, true) && !$all) {
                throw new ValidationException('Die Katalogverwaltung benötigt einen globalen Scope.');
            }
            $areaKeys = array_values(array_unique(array_map('strval', is_array($item['areaKeys'] ?? null) ? $item['areaKeys'] : [])));
            if ($validAreaKeys !== null && array_diff($areaKeys, $validAreaKeys) !== []) {
                throw new ValidationException('Eine Vertretungsfreigabe enthält einen unbekannten Bereich.');
            }
            $applicationIds = array_values(array_unique(array_map('intval', is_array($item['applicationIds'] ?? null) ? $item['applicationIds'] : [])));
            if (array_filter($applicationIds, static fn(int $id): bool => $id < 1) !== []) {
                throw new ValidationException('Eine Vertretungsfreigabe enthält eine ungültige Bewerbungs-ID.');
            }
            sort($applicationIds);
            if (!$all && $areaKeys === [] && $applicationIds === []) {
                throw new ValidationException('Eine Vertretungskraft benötigt einen globalen, Bereichs- oder Einzelakten-Scope.');
            }
            $result[] = compact('uid', 'capabilities', 'all', 'areaKeys', 'applicationIds');
        }
        return $result;
    }

    /** @param array<string,mixed> $configured
     *  @param list<string>|null $validRoleKeys
     *  @return array<string,list<string>>
     */
    private function roleCapabilities(array $configured, ?array $validRoleKeys): array {
        if (array_diff(array_keys($configured), RecruitmentPermissionPolicy::ROLE_ASSIGNABLE_CAPABILITIES) !== []) {
            throw new ValidationException('Eine unbekannte Recruitment-Berechtigung wurde angefordert.');
        }
        $result = [];
        foreach (RecruitmentPermissionPolicy::ROLE_ASSIGNABLE_CAPABILITIES as $capability) {
            $requested = $configured[$capability] ?? [];
            if (!is_array($requested)) {
                throw new ValidationException('Die Rollenzuordnung einer Recruitment-Berechtigung ist ungültig.');
            }
            $roleKeys = array_values(array_unique(array_map(fn(mixed $roleKey): string => $this->identifier($roleKey), $requested)));
            if ($validRoleKeys !== null && array_diff($roleKeys, $validRoleKeys) !== []) {
                throw new ValidationException('Die Berechtigungsmatrix enthält eine unbekannte Organigrammrolle.');
            }
            if ($capability === RecruitmentPermissionPolicy::VIEW_FIRST_GUIDE_DOSSIER
                && array_diff($roleKeys, ['eb']) !== []) {
                throw new ValidationException('Erstbegleitungsakten dürfen ausschließlich der Organigrammrolle Einsatzbegleitung zugeordnet werden.');
            }
            if ($capability === RecruitmentPermissionPolicy::MANAGE_DELEGATIONS
                && array_diff($roleKeys, ['staff_hr']) !== []) {
                throw new ValidationException('Vertretungsfreigaben dürfen ausschließlich durch das Personalreferat und Datenschutzbeauftragte verwaltet werden.');
            }
            if ($validRoleKeys !== null) {
                $roleKeys = array_values(array_filter($validRoleKeys, static fn(string $roleKey): bool => in_array($roleKey, $roleKeys, true)));
            }
            $result[$capability] = $roleKeys;
        }
        return $result;
    }

    private function identifier(mixed $value): string {
        $value = trim((string)$value);
        if ($value === '' || strlen($value) > 255 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new ValidationException('Benutzer- oder Gruppenkennung ist ungültig.');
        }
        return $value;
    }

    /** @return array{version: int, revision: int, valid: bool, roleCapabilities: array<string,list<string>>, representatives: list<array<string, mixed>>} */
    private function defaults(): array {
        return [
            'version' => 2,
            'revision' => 0,
            'valid' => true,
            'roleCapabilities' => [
                ...array_fill_keys(RecruitmentPermissionPolicy::ACTION_CAPABILITIES, ['staff_hr']),
                RecruitmentPermissionPolicy::VIEW_FIRST_GUIDE_DOSSIER => ['eb'],
            ],
            'representatives' => [],
        ];
    }

    /** @return array{version: int, revision: int, valid: bool, roleCapabilities: array<string,list<string>>, representatives: list<array<string, mixed>>} */
    private function deniedSettings(): array {
        return [
            'version' => 2,
            'revision' => 0,
            'valid' => false,
            'roleCapabilities' => array_fill_keys(RecruitmentPermissionPolicy::ROLE_ASSIGNABLE_CAPABILITIES, []),
            'representatives' => [],
        ];
    }

}
