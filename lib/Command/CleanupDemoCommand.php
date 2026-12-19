<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Command;

use OCA\FlzRecruitment\Service\RecruitmentDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Räumt den sicheren Recruitment-Demo-Pack vollständig wieder auf (app-eigene Demodaten und registrierte Demokonten). */
final class CleanupDemoCommand extends Command {
    public function __construct(private RecruitmentDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void {
        $this->setName('flzrecruitment:demo:cleanup')
            ->setDescription($this->t('Entfernt die synthetischen Demo-Stellen, -Bewerbungen und das Demokonto vollständig wieder.'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->cleanup();
        $output->writeln(sprintf(
            '<info>%d Stellen, %d Bewerber*innen, %d Bewerbungen, %d BQ-Durchläufe, %d Vorlagen und %d Interviews wurden als Demo entfernt.</info>',
            $result['jobs'],
            $result['people'],
            $result['applications'],
            $result['basisQualifications'],
            $result['templates'],
            $result['interviews'],
        ));
        $output->writeln((string)$result['deletedUsers'] . ' ' . $this->t('Demokonten und') . ' ' . (string)$result['deletedGroups'] . ' ' . $this->t('Demogruppen entfernt.'));
        return self::SUCCESS;
    }
}
