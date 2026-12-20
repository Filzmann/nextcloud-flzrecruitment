<?php

declare(strict_types=1);

use OCP\Util;

Util::addScript('flzrecruitment', 'shared/api-client');
Util::addScript('flzrecruitment', 'modules/api');
Util::addScript('flzrecruitment', 'admin');
Util::addStyle('flzrecruitment', 'style');

$mail = $_['mailSettings'] ?? ['testMode' => false, 'testRecipient' => '', 'revision' => 0];
$extraction = $_['resumeExtractionSettings'] ?? ['method' => 'rules', 'revision' => 0, 'options' => [], 'runtime' => ['pdfTextAvailable' => false, 'engine' => '']];
$inbound = $_['inboundMailboxes'] ?? ['revision' => 0, 'kopanoDefaultHost' => '', 'mailboxes' => []];
$demoActive = $_['demoActive'] ?? false;
?>
<section id="flzrecruitment-admin" class="section flzrecruitment-admin" aria-labelledby="flzrecruitment-admin-heading">
    <h2 id="flzrecruitment-admin-heading"><?php p($l->t('Filzmann Recruitment')); ?></h2>
    <p><?php p($l->t('Hier werden ausschließlich systemweite Einstellungen gepflegt. Interviewfragen, Mailvorlagen und delegierte Berechtigungen bleiben für das Personalreferat im Recruitment-Arbeitsplatz erreichbar.')); ?></p>

    <form id="recr-admin-mail-form" class="flzrecruitment-admin-card flz-box" data-revision="<?php p((string)$mail['revision']); ?>">
        <h3><?php p($l->t('Mail-Testmodus')); ?></h3>
        <p><?php p($l->t('Im Testmodus werden freigegebene Nachrichten serverseitig an eine zentrale Testadresse umgeleitet.')); ?></p>
        <label><input id="recr-admin-mail-test-mode" type="checkbox" <?php if ($mail['testMode']): ?>checked<?php endif; ?>> <?php p($l->t('Alle Mails an die Testadresse umleiten')); ?></label>
        <label for="recr-admin-mail-test-recipient"><?php p($l->t('Standard-Testadresse')); ?></label>
        <input id="recr-admin-mail-test-recipient" type="email" maxlength="320" value="<?php p($mail['testRecipient']); ?>">
        <button id="recr-admin-mail-submit" type="submit" class="primary"><?php p($l->t('Mail-Testeinstellung speichern')); ?></button>
        <p id="recr-admin-mail-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>
    </form>

    <form id="recr-admin-extraction-form" class="flzrecruitment-admin-card flz-box" data-revision="<?php p((string)$extraction['revision']); ?>">
        <h3><?php p($l->t('Datenextraktion aus Lebensläufen')); ?></h3>
        <p><?php p($extraction['runtime']['pdfTextAvailable'] ? $l->t('Lokales PDF-Textwerkzeug: ') . $extraction['runtime']['engine'] : $l->t('Kein lokales PDF-Textwerkzeug verfügbar. Bereits normalisierter Text wird weiterhin ausgewertet.')); ?></p>
        <label for="recr-admin-extraction-method"><?php p($l->t('Verfahren')); ?></label>
        <select id="recr-admin-extraction-method" required>
            <?php foreach ($extraction['options'] as $option): ?>
                <option value="<?php p($option['value']); ?>" <?php if ($option['value'] === $extraction['method']): ?>selected<?php endif; ?> <?php if (!$option['available']): ?>disabled<?php endif; ?>><?php p($option['label']); ?><?php if (!$option['available']): ?> – <?php p($l->t('noch nicht angebunden')); ?><?php endif; ?></option>
            <?php endforeach; ?>
        </select>
        <p><?php p($l->t('Die lokale Stichworterkennung überträgt keine Bewerbungsdaten an KI-Dienste. Ein lokales Server-Modell ist vorbereitet, aber noch nicht angebunden.')); ?></p>
        <button id="recr-admin-extraction-submit" type="submit" class="primary"><?php p($l->t('Extraktionsverfahren speichern')); ?></button>
        <p id="recr-admin-extraction-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>
    </form>

    <div class="flzrecruitment-admin-card flz-box" id="recr-admin-inbound-card">
        <h3><?php p($l->t('Bewerbungspostfächer (Eingang)')); ?></h3>
        <p><?php p($l->t('Eingehende Bewerbungen werden über konfigurierte Postfächer abgerufen. Kopano und IMAP-Standard nutzen denselben IMAP-Empfangsadapter; für Kopano ist TLS erforderlich. Zugangsdaten werden verschlüsselt und mit sensitivem Flag gespeichert und niemals angezeigt.')); ?></p>

        <form id="recr-admin-inbound-defaults-form">
            <h4><?php p($l->t('Kopano-Servervorgabe')); ?></h4>
            <label for="recr-admin-inbound-kopano-host"><?php p($l->t('Kopano-IMAP-Server (Host)')); ?></label>
            <input id="recr-admin-inbound-kopano-host" type="text" maxlength="255" value="<?php p($inbound['kopanoDefaultHost']); ?>" placeholder="mail.adberlin.org" autocomplete="off">
            <button id="recr-admin-inbound-defaults-submit" type="submit" class="primary"><?php p($l->t('Vorgabe speichern')); ?></button>
            <p id="recr-admin-inbound-defaults-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>
        </form>

        <table id="recr-admin-inbound-table" class="flz-table">
            <thead>
                <tr>
                    <th scope="col"><?php p($l->t('Postfach')); ?></th>
                    <th scope="col"><?php p($l->t('Anbieter')); ?></th>
                    <th scope="col"><?php p($l->t('Server')); ?></th>
                    <th scope="col"><?php p($l->t('Letzter Abruf')); ?></th>
                    <th scope="col"><?php p($l->t('Aktionen')); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($inbound['mailboxes'] as $mailbox): ?>
                <tr>
                    <td><?php p($mailbox['label']); ?> <small><?php p($mailbox['address']); ?></small></td>
                    <td><?php p($mailbox['provider'] === 'kopano' ? $l->t('Kopano') : $l->t('IMAP-Standard')); ?></td>
                    <td><?php p($mailbox['host'] . ':' . (string)$mailbox['port'] . ' · ' . $mailbox['security']); ?></td>
                    <td><?php if (($mailbox['state']['lastError'] ?? null) !== null): ?><?php p($l->t('Fehler: %s', [$mailbox['state']['lastError']])); ?><?php elseif (($mailbox['state']['lastSuccessAt'] ?? null) !== null): ?><?php p($l->t('Erfolgreich: %s · %d importiert', [$mailbox['state']['lastSuccessAt'], (int)$mailbox['state']['imported']])); ?><?php else: ?><?php p($l->t('Noch nie abgerufen')); ?><?php endif; ?></td>
                    <td>
                        <button type="button" data-inbound-action="fill-test" data-inbound-key="<?php p($mailbox['technicalKey']); ?>" data-provider="<?php p($mailbox['provider']); ?>" data-host="<?php p($mailbox['host']); ?>" data-port="<?php p((string)$mailbox['port']); ?>" data-security="<?php p($mailbox['security']); ?>" data-username="<?php p($mailbox['username']); ?>" data-address="<?php p($mailbox['address']); ?>" data-label="<?php p($mailbox['label']); ?>"><?php p($l->t('Verbindung testen')); ?></button>
                        <button type="button" data-inbound-action="fetch" data-inbound-key="<?php p($mailbox['technicalKey']); ?>"><?php p($l->t('Jetzt abrufen')); ?></button>
                        <button type="button" data-inbound-action="delete" data-inbound-key="<?php p($mailbox['technicalKey']); ?>"><?php p($l->t('Löschen')); ?></button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p id="recr-admin-inbound-list-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>

        <form id="recr-admin-inbound-form" data-revision="<?php p((string)$inbound['revision']); ?>">
            <h4><?php p($l->t('Postfach hinzufügen')); ?></h4>
            <label for="recr-admin-inbound-provider"><?php p($l->t('Anbieter')); ?></label>
            <select id="recr-admin-inbound-provider" required>
                <option value="kopano"><?php p($l->t('Kopano')); ?></option>
                <option value="imap"><?php p($l->t('IMAP-Standard')); ?></option>
            </select>
            <label for="recr-admin-inbound-technical-key"><?php p($l->t('Technischer Schlüssel')); ?></label>
            <input id="recr-admin-inbound-technical-key" type="text" maxlength="100" pattern="[a-z0-9][a-z0-9_-]{0,99}" required autocomplete="off">
            <label for="recr-admin-inbound-label"><?php p($l->t('Bezeichnung')); ?></label>
            <input id="recr-admin-inbound-label" type="text" maxlength="255" required>
            <label for="recr-admin-inbound-address"><?php p($l->t('Postfachadresse')); ?></label>
            <input id="recr-admin-inbound-address" type="email" maxlength="320" required>
            <label for="recr-admin-inbound-host"><?php p($l->t('Server (Host)')); ?></label>
            <input id="recr-admin-inbound-host" type="text" maxlength="255" placeholder="mail.adberlin.org" autocomplete="off">
            <label for="recr-admin-inbound-port"><?php p($l->t('Port')); ?></label>
            <input id="recr-admin-inbound-port" type="number" min="1" max="65535" value="993">
            <label for="recr-admin-inbound-security"><?php p($l->t('Sicherheit')); ?></label>
            <select id="recr-admin-inbound-security" required>
                <option value="ssl">TLS/SSL (993)</option>
                <option value="starttls">STARTTLS (143)</option>
                <option value="none"><?php p($l->t('Keine (nur IMAP-Standard)')); ?></option>
            </select>
            <label for="recr-admin-inbound-username"><?php p($l->t('Benutzername')); ?></label>
            <input id="recr-admin-inbound-username" type="text" maxlength="255" required autocomplete="username">
            <label for="recr-admin-inbound-password"><?php p($l->t('Passwort')); ?></label>
            <input id="recr-admin-inbound-password" type="password" maxlength="4096" autocomplete="off" required>
            <label><input id="recr-admin-inbound-enabled" type="checkbox" checked> <?php p($l->t('Abruf aktiv')); ?></label>
            <div>
                <button id="recr-admin-inbound-test" type="button"><?php p($l->t('Verbindung testen')); ?></button>
                <button id="recr-admin-inbound-submit" type="submit" class="primary"><?php p($l->t('Postfach speichern')); ?></button>
            </div>
            <p id="recr-admin-inbound-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"></p>
        </form>
    </div>

    <section class="flzrecruitment-admin-card flz-box" id="recr-admin-demo-card" aria-labelledby="recr-admin-demo-heading">
        <h3 id="recr-admin-demo-heading"><?php p($l->t('Demo-Pack')); ?></h3>
        <p><?php p($l->t('Der Demo-Pack legt ausschließlich synthetische Demodaten (Stellen, Bewerber*innen, Bewerbungen, BQ- und Interviewdaten) sowie das Demokonto flz-demo-recruiting-hr an und kann vollständig wieder aufgeräumt werden. Fremddaten werden dabei nicht verändert.')); ?></p>
        <p id="recr-admin-demo-status" class="flzrecruitment-admin-status" role="status" aria-live="polite"><?php p($demoActive ? $l->t('Demo-Pack ist aktiv.') : $l->t('Demo-Pack ist nicht aktiv.')); ?></p>
        <p id="recr-admin-demo-notice" class="flzrecruitment-admin-status" role="status" aria-live="polite" hidden></p>
        <p>
            <label for="recr-admin-demo-confirm"><input id="recr-admin-demo-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Installation synthetischer Demodaten.')); ?></label>
            <button id="recr-admin-demo-install" type="button" class="primary" disabled><?php p($l->t('Demo-Pack installieren')); ?></button>
        </p>
        <p>
            <label for="recr-admin-demo-cleanup-confirm"><input id="recr-admin-demo-cleanup-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Entfernung der synthetischen Demodaten.')); ?></label>
            <button id="recr-admin-demo-cleanup" type="button" disabled><?php p($l->t('Demo-Pack entfernen')); ?></button>
        </p>
    </section>
</section>
