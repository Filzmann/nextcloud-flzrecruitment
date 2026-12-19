<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Command;

use OCA\FlzRecruitment\Service\RecruitmentDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Stellt den sicheren Recruitment-Demo-Pack (synthetische Daten + Demokonto) für automatisierte Staging-Setups bereit. */
final class SeedDemoCommand extends Command {
    public function __construct(private RecruitmentDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void {
        $this->setName('flzrecruitment:demo:seed')
            ->setDescription($this->t('Erzeugt wiederholbar synthetische Stellen, Bewerber*innen, Bewerbungen, BQ- und Interviewdaten samt Demokonto.'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->install();
        $output->writeln(sprintf(
            '<info>%d Stellen, %d Bewerber*innen, %d Bewerbungen, %d BQ-Durchläufe und %d Vorlagen sind als Demo verfügbar.</info>',
            $result['jobs'],
            $result['people'],
            $result['applications'],
            $result['basisQualifications'],
            $result['templates'],
        ));
        return self::SUCCESS;
    }
}
