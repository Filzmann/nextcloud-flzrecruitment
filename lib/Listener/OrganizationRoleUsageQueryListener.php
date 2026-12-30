<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Listener;

use OCA\FlzRecruitment\Service\JobResponsibilityService;
use OCA\FlzRecruitment\Service\RecruitmentPermissionSettingsService;
use OCA\FlzOrganization\PublicApi\V1\OrganizationRoleUsageQueryEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Meldet flz_organization, welche Organisations-Rollenschlüssel die Recruitment-App-Logik
 * verwendet: die persistierte Berechtigungsmatrix (AppConfig) plus die hartkodierten
 * Berufsgruppen-Rollenschlüssel der Stellenverantwortung. Standalone-Zustand:
 * Provider-Klasse fehlt -> es wird nichts gemeldet.
 *
 * @template-implements IEventListener<OrganizationRoleUsageQueryEvent>
 */
final class OrganizationRoleUsageQueryListener implements IEventListener {
    public function __construct(private RecruitmentPermissionSettingsService $permissions) {}

    public function handle(Event $event): void {
        if (!$event instanceof OrganizationRoleUsageQueryEvent) return;
        $keys = [];
        foreach ($this->permissions->allUsedRoleKeys() as $roleKey) {
            $keys[$roleKey] = true;
        }
        foreach (JobResponsibilityService::allProfessionRoleKeys() as $roleKey) {
            $keys[$roleKey] = true;
        }
        $list = array_keys($keys);
        sort($list, SORT_STRING);
        // Literal statt Application::APP_ID: so bleibt der Listener ohne NC-Framework testbar.
        $event->provideUsedRoleKeys('flzrecruitment', $list);
    }
}
