<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Service;

use OCP\IL10N;
use OCP\IUser;

/** Nur Berechtigungen und statische UI-Texte für die OrgSuite-Vorschau. */
final class SuiteViewProvider
{
    public function __construct(
        private RecruitmentAccessService $access,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function __invoke(IUser $target, bool $includeControls): array
    {
        $capabilities = $this->access->availableCapabilitiesFor($target, $includeControls);
        $sections = [];
        if ($capabilities !== null && $includeControls)
        {
            foreach ([
                RecruitmentPermissionPolicy::MANAGE_UNASSIGNED_INBOX => $this->l10n->t('Posteingang'),
                RecruitmentPermissionPolicy::VIEW_DOSSIER => $this->l10n->t('Bewerbungen'),
                RecruitmentPermissionPolicy::MANAGE_CATALOG => $this->l10n->t('Stellen'),
                RecruitmentPermissionPolicy::MANAGE_BASIS_QUALIFICATION => $this->l10n->t('Basisqualifikationen'),
                RecruitmentPermissionPolicy::MANAGE_CANDIDATE_POOL => $this->l10n->t('Rückstellungen'),
                RecruitmentPermissionPolicy::VIEW_HIRING_DATA => $this->l10n->t('Vertragsvorbereitung'),
            ] as $capability => $label)
            {
                if ($capabilities[$capability] ?? false)
                {
                    $sections[] = ['label' => $label, 'controls' => []];
                }
            }
            $settings = [];
            if ($capabilities[RecruitmentPermissionPolicy::MANAGE_CATALOG] || $capabilities[RecruitmentPermissionPolicy::INTERVIEW])
            {
                $settings[] = $this->l10n->t('Interviewfragen');
            }
            if ($capabilities[RecruitmentPermissionPolicy::MANAGE_MAIL_TEMPLATES])
            {
                $settings[] = $this->l10n->t('Mailvorlagen');
            }
            if ($capabilities[RecruitmentPermissionPolicy::MANAGE_DELEGATIONS])
            {
                $settings[] = $this->l10n->t('Berechtigungen');
            }
            if ($capabilities[RecruitmentPermissionPolicy::MANAGE_CANDIDATE_POOL])
            {
                $settings[] = $this->l10n->t('Datenschutz & Rückstellungen');
            }
            if ($settings !== [])
            {
                $sections[] = ['label' => $this->l10n->t('Einstellungen'), 'controls' => $settings];
            }
        }
        return ['visible' => $capabilities !== null, 'sections' => $sections, 'complete' => $capabilities === null];
    }
}
