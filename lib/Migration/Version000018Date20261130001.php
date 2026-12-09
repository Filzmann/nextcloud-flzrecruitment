<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Migration;

use Closure;
use OCA\FlzRecruitment\BackgroundJob\InboundMailboxFetchJob;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Registriert den Postfach-Abrufjob additiv auch bei bereits installierten App-Versionen. */
final class Version000018Date20261130001 extends SimpleMigrationStep {
    public function __construct(private IJobList $jobs) {}

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
        if (!$this->jobs->has(InboundMailboxFetchJob::class, null)) {
            $this->jobs->add(InboundMailboxFetchJob::class);
        }
    }
}
