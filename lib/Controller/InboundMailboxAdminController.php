<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Controller;

use OCA\FlzRecruitment\AppInfo\Application;
use OCA\FlzRecruitment\Exception\AccessDeniedException;
use OCA\FlzRecruitment\Exception\ConflictException;
use OCA\FlzRecruitment\Exception\InboundMailboxException;
use OCA\FlzRecruitment\Exception\NotFoundException;
use OCA\FlzRecruitment\Exception\ValidationException;
use OCA\FlzRecruitment\Service\InboundMailboxFetchService;
use OCA\FlzRecruitment\Service\InboundMailboxSettingsService;
use OCA\FlzRecruitment\Service\RecruitmentAccessService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * HTTP-Adapter für die systemweite Eingangskonfiguration der Bewerbungspostfächer
 * (Kopano und IMAP-Standard). Ausschließlich native Nextcloud-Admins; schreibende
 * Routen bleiben CSRF-geschützt. Antworten enthalten niemals Secrets.
 */
final class InboundMailboxAdminController extends Controller {
    public function __construct(IRequest $request,
        private RecruitmentAccessService $access,
        private InboundMailboxSettingsService $settings,
        private InboundMailboxFetchService $fetch,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null) {
        parent::__construct(Application::APP_ID, $request);
    }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    public function listMailboxes(): JSONResponse {
        return $this->respond(function (): array {
            $this->requireAdmin();
            return $this->settings->list();
        });
    }

    #[NoAdminRequired]
    public function createMailbox(
        string $technicalKey,
        string $label,
        string $address,
        string $provider,
        string $host,
        int $port,
        string $security,
        string $username,
        string $password,
        bool $enabled,
        int $revision,
    ): JSONResponse {
        return $this->respond(function () use ($technicalKey, $label, $address, $provider, $host, $port, $security, $username, $password, $enabled, $revision): array {
            $this->requireAdmin();
            return $this->settings->save([
                'technicalKey' => $technicalKey,
                'label' => $label,
                'address' => $address,
                'provider' => $provider,
                'host' => $host,
                'port' => $port,
                'security' => $security,
                'username' => $username,
                'enabled' => $enabled,
            ], $password, $revision) + ['revision' => $this->settings->revision()];
        }, Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    public function updateMailbox(
        string $technicalKey,
        string $label,
        string $address,
        string $provider,
        string $host,
        int $port,
        string $security,
        string $username,
        string $password,
        bool $enabled,
        int $revision,
    ): JSONResponse {
        return $this->respond(function () use ($technicalKey, $label, $address, $provider, $host, $port, $security, $username, $password, $enabled, $revision): array {
            $this->requireAdmin();
            return $this->settings->save([
                'technicalKey' => $technicalKey,
                'label' => $label,
                'address' => $address,
                'provider' => $provider,
                'host' => $host,
                'port' => $port,
                'security' => $security,
                'username' => $username,
                'enabled' => $enabled,
            ], $password, $revision) + ['revision' => $this->settings->revision()];
        });
    }

    #[NoAdminRequired]
    public function deleteMailbox(string $technicalKey, int $revision): JSONResponse {
        return $this->respond(function () use ($technicalKey, $revision): array {
            $this->requireAdmin();
            $this->settings->delete($technicalKey, $revision);
            return ['revision' => $this->settings->revision(), 'deleted' => $technicalKey];
        });
    }

    /** Read-only Verbindungstest einer ad-hoc Konfiguration; das Passwort wird nicht gespeichert. */
    #[NoAdminRequired]
    public function testMailbox(
        string $provider,
        string $host,
        int $port,
        string $security,
        string $username,
        string $password,
    ): JSONResponse {
        return $this->respond(function () use ($provider, $host, $port, $security, $username, $password): array {
            $this->requireAdmin();
            $this->fetch->testAdHoc([
                'technicalKey' => 'ad-hoc-test',
                'label' => 'ad-hoc-test',
                'provider' => $provider,
                'host' => $host,
                'port' => $port,
                'security' => $security,
                'username' => $username,
                'enabled' => true,
            ], $password);
            return ['ok' => true];
        });
    }

    /** Löst einen manuellen Abruf eines konfigurierten Postfachs aus. */
    #[NoAdminRequired]
    public function fetchMailbox(string $technicalKey): JSONResponse {
        return $this->respond(function () use ($technicalKey): array {
            $this->requireAdmin();
            foreach ($this->settings->list()['mailboxes'] as $mailbox) {
                if ($mailbox['technicalKey'] === $technicalKey) {
                    return $this->fetch->fetchMailbox($mailbox) + ['state' => $this->settings->state($technicalKey)];
                }
            }
            throw new NotFoundException('Das Postfach ist nicht konfiguriert.');
        });
    }

    #[NoAdminRequired]
    public function defaults(): JSONResponse {
        return $this->respond(function (): array {
            $this->requireAdmin();
            return ['kopanoDefaultHost' => $this->settings->kopanoDefaultHost()];
        });
    }

    #[NoAdminRequired]
    public function saveDefaults(string $kopanoDefaultHost): JSONResponse {
        return $this->respond(function () use ($kopanoDefaultHost): array {
            $this->requireAdmin();
            return ['kopanoDefaultHost' => $this->settings->saveKopanoDefaultHost($kopanoDefaultHost)];
        });
    }

    private function requireAdmin(): void {
        if (!$this->access->isNextcloudAdmin()) {
            throw new AccessDeniedException('Nur native Nextcloud-Administratoren dürfen die Postfacheingangskonfiguration ändern.');
        }
    }

    private function respond(callable $operation, int $successStatus = Http::STATUS_OK): JSONResponse {
        try {
            return new JSONResponse($operation(), $successStatus);
        } catch (\Throwable $error) {
            return $this->errorResponse($error);
        }
    }

    private function errorResponse(\Throwable $error): JSONResponse {
        if ($error instanceof AccessDeniedException) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_FORBIDDEN);
        }
        if ($error instanceof NotFoundException) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_NOT_FOUND);
        }
        if ($error instanceof ConflictException) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_CONFLICT);
        }
        if ($error instanceof ValidationException || $error instanceof InboundMailboxException) {
            return new JSONResponse(['message' => $this->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        }
        $this->logger->error('Filzmann-Recruitment-Postfachaktion fehlgeschlagen.', ['exceptionClass' => $error::class]);
        return new JSONResponse(
            ['message' => $this->t('Die Anfrage konnte technisch nicht verarbeitet werden.')],
            Http::STATUS_INTERNAL_SERVER_ERROR,
        );
    }
}
