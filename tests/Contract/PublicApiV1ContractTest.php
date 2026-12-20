<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) { class Event { public function __construct() {} } }
    if (!interface_exists(IEventDispatcher::class)) { interface IEventDispatcher { public function dispatchTyped(Event $event): Event; } }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzRecruitment\PublicApi\V1\ApplicationHiredEvent;
    use OCA\FlzRecruitment\PublicApi\V1\Contract;
    use OCP\EventDispatcher\Event;
    use OCP\EventDispatcher\IEventDispatcher;

    $fail = static function (string $message): void { throw new RuntimeException($message); };

    // --- Versionshandshake: Contract-Klasse mit APP_ID/VERSION/supports ---
    if (Contract::APP_ID !== 'flzrecruitment') $fail('Contract::APP_ID muss flzrecruitment sein.');
    if (Contract::VERSION !== '1.0') $fail('Contract::VERSION muss 1.0 sein.');
    if (!Contract::supports('1.0')) $fail('Contract::supports muss die eigene VERSION 1.0 bestätigen.');
    foreach (['', '0.9', '1.1', '1.0.0', '2.0'] as $version) {
        if (Contract::supports($version)) $fail('Contract::supports darf fremde Version nicht bestätigen: ' . $version);
    }

    // --- Das Event trägt die Vertragsversion (additive Kopplung an den Handshake) ---
    if (ApplicationHiredEvent::CONTRACT_VERSION !== Contract::VERSION) $fail('ApplicationHiredEvent::CONTRACT_VERSION muss Contract::VERSION entsprechen.');
    if ((new ApplicationHiredEvent(7, 'approved_for_hire', 'a', 'hr-user', new DateTimeImmutable()))->contractVersion() !== Contract::VERSION) {
        $fail('ApplicationHiredEvent::contractVersion muss Contract::VERSION liefern.');
    }

    // --- Minimale V1-Grenze: das Event liegt final im öffentlichen V1-Namespace ---
    $reflection = new ReflectionClass(ApplicationHiredEvent::class);
    if (!$reflection->isFinal()) $fail('ApplicationHiredEvent muss final sein (stabile V1-Grenze).');
    if ($reflection->getNamespaceName() !== 'OCA\\FlzRecruitment\\PublicApi\\V1') $fail('ApplicationHiredEvent muss im Namespace OCA\\FlzRecruitment\\PublicApi\\V1 liegen.');
    if (!$reflection->isSubclassOf(Event::class)) $fail('ApplicationHiredEvent muss ein OCP-Event sein.');

    // --- Datenminimierung: nur Vorgangs-/Organisationskennungen, keine Namen oder Kontaktdaten ---
    $propertyNames = array_map(static fn(ReflectionProperty $p): string => $p->getName(), $reflection->getProperties());
    sort($propertyNames);
    $expected = ['applicationId', 'areaKey', 'actorUid', 'fromStatus', 'occurredAt'];
    sort($expected);
    if ($propertyNames !== $expected) $fail('Event-Datenumfang abgewichen: ' . json_encode($propertyNames));

    // --- Fail-closed: ohne Listener ist das Event ein gültiger No-Op (kein Fehler, keine Rechte) ---
    $noOpDispatcher = new class implements IEventDispatcher {
        public function dispatchTyped(Event $event): Event { return $event; }
    };
    $event = new ApplicationHiredEvent(7, 'approved_for_hire', 'area-south', 'hr-user', new DateTimeImmutable('2026-11-28T10:00:00Z'));
    $noOpDispatcher->dispatchTyped($event);
    if ($event->applicationId() !== 7 || $event->fromStatus() !== 'approved_for_hire' || $event->areaKey() !== 'area-south') {
        $fail('Event-Payload muss unverändert durchgereicht werden.');
    }

    // --- InvalidArgument bei manipulierten Werten ---
    foreach ([[0, 'approved_for_hire', 'a', 'hr-user'], [7, 'hired', 'a', 'hr-user'], [7, 'approved_for_hire', 'bad key!', 'hr-user'], [7, 'approved_for_hire', 'a', 'bad uid!']] as $args) {
        try {
            new ApplicationHiredEvent($args[0], $args[1], $args[2], $args[3], new DateTimeImmutable());
            $fail('ApplicationHiredEvent akzeptiert ungültige Werte: ' . json_encode($args));
        } catch (InvalidArgumentException) {
        }
    }

    echo "PublicApiV1ContractTest: OK\n";
}
