<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace OCA\FlzRecruitment\Service {
    if (!class_exists(RecruitmentDemoPackService::class, false)) {
        class RecruitmentDemoPackService {
            /** @var list<bool> */
            public array $setActiveCalls = [];
            public function setActive(bool $active): void { $this->setActiveCalls[] = $active; }
        }
    }
}

namespace {

    use OCA\FlzRecruitment\Listener\DemoContentStateChangedListener;
    use OCA\FlzRecruitment\Service\RecruitmentDemoPackService;
    use OCA\FlzRecruitment\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use OCP\EventDispatcher\Event;
    use RecruitmentTests\TestRunner;

    use function RecruitmentTests\assertSame;

    TestRunner::test('listener maps the shared demo state event 1:1 onto the app pack status', static function (): void {
        $pack = new RecruitmentDemoPackService();
        $listener = new DemoContentStateChangedListener($pack);

        $listener->handle(new DemoContentStateChangedEvent(true));
        $listener->handle(new DemoContentStateChangedEvent(false));
        assertSame([true, false], $pack->setActiveCalls);

        $listener->handle(new Event());
        assertSame(2, count($pack->setActiveCalls), 'Fremde Events duerfen den Demo-Status nicht veraendern.');
    });
}
