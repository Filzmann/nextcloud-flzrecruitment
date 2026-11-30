<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\BackgroundJob;

use OCA\FlzRecruitment\Service\InboundMailboxFetchService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/** Ruft alle aktivierten Bewerbungspostfächer regelmäßig über den IMAP-Adapter ab. */
final class InboundMailboxFetchJob extends TimedJob {
    public function __construct(ITimeFactory $time, private InboundMailboxFetchService $fetch) {
        parent::__construct($time);
        $this->setInterval(900);
    }

    protected function run($argument): void {
        $this->fetch->fetchAllEnabled();
    }
}
