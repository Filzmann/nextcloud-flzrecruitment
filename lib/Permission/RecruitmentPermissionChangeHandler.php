<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Permission;

use DomainException;
use InvalidArgumentException;
use OCA\FlzRecruitment\Exception\ValidationException;
use OCA\FlzRecruitment\Service\RecruitmentPermissionPolicy;
use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (right-change).
 *
 * Native Ablage: pro Capability die Liste der Organigrammrollen in
 * permission_settings (roleCapabilities in AppConfig). grant/revoke bildet die
 * gewählte Gruppe über den Organigramm-Snapshot auf die Rolle ab und schreibt
 * ausschließlich diese native Liste. Zeilen anderer Apps und unbekannte
 * Capability-Keys bleiben read-only bzw. werden abgelehnt; fachliche
 * Rollen-Schranken (z. B. Erstbegleitungsakten nur Einsatzbegleitung) greifen
 * in der Service-Normalisierung und bleiben damit serverseitig durchgesetzt.
 */
final class RecruitmentPermissionChangeHandler implements DetailedPermissionChangeHandler
{
    private const APP_ID = 'flzrecruitment';

    public function __construct(
        private RecruitmentPermissionSettingsService $settings,
    ) {
    }

    public function descriptor(): PermissionChangeHandlerDescriptor
    {
        return new PermissionChangeHandlerDescriptor(self::APP_ID, 'Recruiting', '1.0', ['right-change']);
    }

    public function supports(string $objectType, string $object, string $appId): bool
    {
        return $appId === self::APP_ID;
    }

    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool
    {
        return $appId === self::APP_ID
            && in_array($permission, RecruitmentPermissionPolicy::ACTION_CAPABILITIES, true);
    }

    public function grant(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function revoke(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        if (!$this->supportsDetailed($objectType, $object, $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        try {
            $result = $this->settings->setGroupAssigned($permission, $group, true);
        } catch (ValidationException $e) {
            throw new InvalidArgumentException($e->getMessage(), 0, $e);
        }

        return ['before' => $this->encode($result['before']), 'after' => $this->encode($result['after'])];
    }

    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        if (!$this->supportsDetailed($objectType, $object, $permission, $appId)) {
            throw new InvalidArgumentException('Unbekannte Berechtigungszeile.');
        }
        try {
            $result = $this->settings->setGroupAssigned($permission, $group, false);
        } catch (ValidationException $e) {
            throw new InvalidArgumentException($e->getMessage(), 0, $e);
        }

        return ['before' => $this->encode($result['before']), 'after' => $this->encode($result['after'])];
    }

    /** @param list<string> $roles */
    private function encode(array $roles): string
    {
        return (string)json_encode(array_values($roles), JSON_UNESCAPED_UNICODE);
    }
}
