<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Service;

use OCA\FlzRecruitment\AppInfo\Application;
use OCA\FlzRecruitment\Exception\ConflictException;
use OCA\FlzRecruitment\Exception\NotFoundException;
use OCA\FlzRecruitment\Exception\ValidationException;
use OCP\IAppConfig;
use OCP\Security\ICrypto;

/**
 * Administrativ konfigurierte Bewerbungspostfächer (Eingang).
 * Die Konfiguration liegt app-weit im nativen IAppConfig; das Passwort wird
 * ausschließlich ICrypto-verschlüsselt und mit sensitivem Flag abgelegt und
 * erscheint nie in Listen, Logs oder Antworten.
 */
final class InboundMailboxSettingsService {
    public const PROVIDER_KOPANO = 'kopano';
    public const PROVIDER_IMAP = 'imap';
    public const PROVIDERS = [self::PROVIDER_KOPANO, self::PROVIDER_IMAP];
    public const SECURITY_SSL = 'ssl';
    public const SECURITY_STARTTLS = 'starttls';
    public const SECURITY_NONE = 'none';
    public const SECURITY_MODES = [self::SECURITY_SSL, self::SECURITY_STARTTLS, self::SECURITY_NONE];
    private const KEY_LIST = 'inbound_mailboxes';
    private const KEY_REVISION = 'inbound_mailboxes_revision';
    private const KEY_SECRET_PREFIX = 'inbound_mailbox_secret_';
    private const KEY_STATE_PREFIX = 'inbound_mailbox_state_';
    private const KEY_KOPANO_HOST = 'inbound_kopano_default_host';
    private const IMAP_MAILBOX = 'INBOX';

    public function __construct(private IAppConfig $config, private ICrypto $crypto) {
    }

    /**
     * @return array{revision: int, kopanoDefaultHost: string, mailboxes: list<array<string,mixed>>}
     */
    public function list(): array {
        return [
            'revision' => $this->revision(),
            'kopanoDefaultHost' => $this->kopanoDefaultHost(),
            'mailboxes' => array_map(
                fn (array $mailbox): array => $mailbox + [
                    'hasSecret' => $this->config->getValueString(Application::APP_ID, self::KEY_SECRET_PREFIX . $mailbox['technicalKey']) !== '',
                    'state' => $this->state((string)$mailbox['technicalKey']),
                ],
                $this->mailboxes(),
            ),
        ];
    }

    /**
     * Legt ein Postfach an oder aktualisiert es. Ein leeres Passwort bei einer
     * Aktualisierung behält das gespeicherte Secret.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed> gespeicherte Konfiguration ohne Secret
     */
    public function save(array $input, string $password, int $expectedRevision): array {
        if ($this->revision() !== $expectedRevision) {
            throw new ConflictException('Die Postfachkonfiguration wurde zwischenzeitlich geändert.');
        }
        $mailbox = $this->validate($input, $password !== '');
        $mailboxes = $this->mailboxes();
        $replaced = false;
        foreach ($mailboxes as $index => $existing) {
            if ($existing['technicalKey'] === $mailbox['technicalKey']) {
                $mailboxes[$index] = $mailbox;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $mailboxes[] = $mailbox;
        }
        if ($password !== '') {
            $this->config->setValueString(
                Application::APP_ID,
                self::KEY_SECRET_PREFIX . $mailbox['technicalKey'],
                $this->crypto->encrypt(json_encode(['password' => $password], JSON_THROW_ON_ERROR)),
                false,
                true,
            );
        } elseif (!$replaced) {
            throw new ValidationException('Beim Anlegen eines Postfachs ist ein Passwort erforderlich.');
        }
        $this->config->setValueString(Application::APP_ID, self::KEY_LIST, json_encode(array_values($mailboxes), JSON_THROW_ON_ERROR));
        $this->config->setValueString(Application::APP_ID, self::KEY_REVISION, (string)($expectedRevision + 1));
        return $mailbox;
    }

    public function delete(string $technicalKey, int $expectedRevision): void {
        if ($this->revision() !== $expectedRevision) {
            throw new ConflictException('Die Postfachkonfiguration wurde zwischenzeitlich geändert.');
        }
        $mailboxes = $this->mailboxes();
        $remaining = array_values(array_filter(
            $mailboxes,
            static fn (array $mailbox): bool => $mailbox['technicalKey'] !== $technicalKey,
        ));
        if (count($remaining) === count($mailboxes)) {
            throw new NotFoundException('Das Postfach ist nicht konfiguriert.');
        }
        // Secret und Laufzeitzustand werden mit leerem Wert überschrieben; das bleibt kompatibel mit dem minimalen IAppConfig-Vertrag der Tests.
        $this->config->setValueString(Application::APP_ID, self::KEY_SECRET_PREFIX . $technicalKey, '', false, true);
        $this->config->setValueString(Application::APP_ID, self::KEY_STATE_PREFIX . $technicalKey, '');
        $this->config->setValueString(Application::APP_ID, self::KEY_LIST, json_encode($remaining, JSON_THROW_ON_ERROR));
        $this->config->setValueString(Application::APP_ID, self::KEY_REVISION, (string)($expectedRevision + 1));
    }

    /** Entschlüsselt das gespeicherte Postfachpasswort; null wenn keines hinterlegt ist. */
    public function secret(string $technicalKey): ?string {
        $raw = $this->config->getValueString(Application::APP_ID, self::KEY_SECRET_PREFIX . $technicalKey);
        if ($raw === '') {
            return null;
        }
        try {
            $decoded = json_decode($this->crypto->decrypt($raw), true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        $password = is_array($decoded) ? (string)($decoded['password'] ?? '') : '';
        return $password === '' ? null : $password;
    }

    public function kopanoDefaultHost(): string {
        return trim($this->config->getValueString(Application::APP_ID, self::KEY_KOPANO_HOST));
    }

    public function saveKopanoDefaultHost(string $host): string {
        $host = $this->validateHost(trim($host), true);
        $this->config->setValueString(Application::APP_ID, self::KEY_KOPANO_HOST, $host);
        return $host;
    }

    /** @return array<string,mixed> */
    public function state(string $technicalKey): array {
        $raw = $this->config->getValueString(Application::APP_ID, self::KEY_STATE_PREFIX . $technicalKey);
        if ($raw === '') {
            return $this->emptyState();
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded + $this->emptyState() : $this->emptyState();
    }

    /** @param array<string,mixed> $state */
    public function saveState(string $technicalKey, array $state): void {
        $this->config->setValueString(
            Application::APP_ID,
            self::KEY_STATE_PREFIX . $technicalKey,
            json_encode($state + $this->emptyState(), JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string,mixed> */
    public function emptyState(): array {
        return [
            'lastRunAt' => null,
            'lastSuccessAt' => null,
            'lastError' => null,
            'lastUid' => 0,
            'uidValidity' => null,
            'imported' => 0,
            'skipped' => 0,
        ];
    }

    public function revision(): int {
        return (int)$this->config->getValueString(Application::APP_ID, self::KEY_REVISION, '0');
    }

    /** @return list<array<string,mixed>> */
    private function mailboxes(): array {
        $raw = $this->config->getValueString(Application::APP_ID, self::KEY_LIST, '[]');
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $mailbox) {
            if (is_array($mailbox) && isset($mailbox['technicalKey'])) {
                $result[] = $mailbox;
            }
        }
        return $result;
    }

    /**
     * Validiert eine ad-hoc übergebene Postfachkonfiguration (z. B. Verbindungstest),
     * ohne etwas zu speichern.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed> normalisierte Konfiguration ohne Secret
     */
    public function validateAdHoc(array $input): array {
        // Die Adresse ist für den reinen Verbindungstest fachlich irrelevant; sie wird nur zur Validierung benötigt.
        $input['address'] = 'postfach@example.org';
        return $this->validate($input, true);
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed> normalisierte Konfiguration ohne Secret
     */
    private function validate(array $input, bool $hasPassword): array {
        $technicalKey = trim((string)($input['technicalKey'] ?? ''));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/', $technicalKey) !== 1) {
            throw new ValidationException('Der technische Postfachschlüssel ist ungültig.');
        }
        $label = trim((string)($input['label'] ?? ''));
        if ($label === '' || strlen($label) > 255) {
            throw new ValidationException('Die Postfachbezeichnung ist ungültig.');
        }
        $address = strtolower(trim((string)($input['address'] ?? '')));
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || strlen($address) > 320) {
            throw new ValidationException('Die Postfachadresse ist ungültig.');
        }
        $provider = (string)($input['provider'] ?? '');
        if (!in_array($provider, self::PROVIDERS, true)) {
            throw new ValidationException('Der Postfachanbieter ist ungültig.');
        }
        $security = (string)($input['security'] ?? '');
        if (!in_array($security, self::SECURITY_MODES, true)) {
            throw new ValidationException('Der Sicherheitsmodus ist ungültig.');
        }
        if ($provider === self::PROVIDER_KOPANO && $security === self::SECURITY_NONE) {
            throw new ValidationException('Für Kopano-Postfächer ist TLS erforderlich.');
        }
        $host = trim((string)($input['host'] ?? ''));
        if ($host === '' && $provider === self::PROVIDER_KOPANO) {
            $host = $this->kopanoDefaultHost();
        }
        $host = $this->validateHost($host, false);
        $port = (int)($input['port'] ?? 0);
        if ($port === 0) {
            $port = $security === self::SECURITY_SSL ? 993 : 143;
        }
        if ($port < 1 || $port > 65535) {
            throw new ValidationException('Der Postfachport ist ungültig.');
        }
        $username = trim((string)($input['username'] ?? ''));
        if ($username === '' || strlen($username) > 255) {
            throw new ValidationException('Der Postfachbenutzername ist ungültig.');
        }
        if (!$hasPassword && !$this->hasStoredSecret($technicalKey)) {
            throw new ValidationException('Es ist kein Postfachpasswort hinterlegt.');
        }
        return [
            'technicalKey' => $technicalKey,
            'label' => $label,
            'address' => $address,
            'provider' => $provider,
            'host' => $host,
            'port' => $port,
            'security' => $security,
            'username' => $username,
            'mailbox' => self::IMAP_MAILBOX,
            'enabled' => (bool)($input['enabled'] ?? true),
        ];
    }

    private function validateHost(string $host, bool $allowEmpty): string {
        if ($host === '') {
            if ($allowEmpty) {
                return '';
            }
            throw new ValidationException('Der Postfachserver ist erforderlich.');
        }
        if (strlen($host) > 255
            || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', strtolower($host)) !== 1
            && filter_var($host, FILTER_VALIDATE_IP) === false) {
            throw new ValidationException('Der Postfachserver ist ungültig.');
        }
        return strtolower($host);
    }

    private function hasStoredSecret(string $technicalKey): bool {
        return $this->config->getValueString(Application::APP_ID, self::KEY_SECRET_PREFIX . $technicalKey) !== '';
    }
}
