<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\AppInfo;

use OCA\FlzRecruitment\Listener\SuiteViewProviderListener;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;

use OCA\FlzRecruitment\Contract\InboundMailboxAdapter;
use OCA\FlzRecruitment\Contract\MailAttachmentStorage;
use OCA\FlzRecruitment\Contract\PdfTextExtractor;
use OCA\FlzRecruitment\Contract\CandidatePoolStore;
use OCA\FlzRecruitment\Contract\MailInboxStore;
use OCA\FlzRecruitment\Contract\DocumentFieldLinkStore;
use OCA\FlzRecruitment\Contract\OutboundMailTransport;
use OCA\FlzRecruitment\Contract\StatusMailOutboxStore;
use OCA\FlzRecruitment\Contract\DocumentReviewStore;
use OCA\FlzRecruitment\Listener\DemoContentStateChangedListener;
use OCA\FlzRecruitment\Listener\OrganizationRoleUsageQueryListener;
use OCA\FlzRecruitment\Listener\StandaloneNavigationListener;
use OCA\FlzOrganization\PublicApi\V1\OrganizationRoleUsageQueryEvent;
use OCA\FlzRecruitment\Permission\NextcloudRecruitmentPermissionSource;
use OCA\FlzRecruitment\Permission\RecruitmentPermissionChangeHandlerListener;
use OCA\FlzRecruitment\Permission\RecruitmentPermissionProviderListener;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\GroupTemporaryAdminAccessManagerPolicy;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCA\FlzRecruitment\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCA\FlzRecruitment\Permission\RecruitmentPermissionSourceInterface;
use OCA\FlzRecruitment\Privacy\RecruitmentPrivacyProviderListener;
use OCA\FlzRecruitment\Privacy\RecruitmentProcessingMetadataProviderListener;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCA\FlzRecruitment\Repository\RecruitmentRepository;
use OCA\FlzRecruitment\Service\AppDataMailAttachmentStorage;
use OCA\FlzRecruitment\Service\NextcloudOutboundMailTransport;
use OCA\FlzRecruitment\Service\LocalPdfTextExtractor;
use OCA\FlzRecruitment\Mail\ImapInboundMailboxAdapter;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\App\IAppManager;
use OC\CapabilitiesManager;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\IGroupManager;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use Throwable;

final class Application extends App implements IBootstrap {
    public const APP_ID = 'flzrecruitment';

    public function __construct(array $urlParams = []) {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void
    {
        $context->registerEventListener(RegisterSuiteViewProvidersEvent::class, SuiteViewProviderListener::class);
        $context->registerCapability(\OCA\FlzRecruitment\Capability\ProductFamilyCapability::class);
        // Standalone-Navigation konsumiert das zentrale SuiteNavigation-Modul aus
        // flz_shared 0.5.0 (Vendor-Bundle); der orgsuite-SuiteMenuCapability-Vertrag
        // wird ausschliesslich ueber die oeffentliche OCP-Capabilities-API gelesen.
        $context->registerService(StandaloneNavigationListener::class, static function ($c): StandaloneNavigationListener {
            try {
                $capabilities = $c->get(CapabilitiesManager::class);
            } catch (Throwable) {
                // Kein aufloesbarer CapabilitiesManager: Listener faellt auf leere Capabilities zurueck.
                $capabilities = null;
            }
            return new StandaloneNavigationListener(
                $c->get(IUserSession::class),
                $c->get(IAppManager::class),
                $c->get(INavigationManager::class),
                $capabilities,
                $c->get(IURLGenerator::class),
                $c->get(IL10N::class),
            );
        });
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);

        // Gemeinsamer Demo-Content-Vertrag V1 (DC-01): zentraler Aktiv-/Deaktivierungs-Status wird app-eigen abgebildet.
        $context->registerEventListener(DemoContentStateChangedEvent::class, DemoContentStateChangedListener::class);

        // Event-Listener nur registrieren, wenn die Event-Klassen existieren (Provider-Apps kontrolliert fehlen koennen)
                // App-Praesenz statt class_exists auf die Fremdklasse: ein frueher class_exists-
        // Aufruf (App-Boot-Reihenfolge) wuerde den Autoload-Fehlschlag im Composer-Loader
        // cachen und die Event-Klasse des Providers fuer den ganzen Prozess unladbar machen.
        $appManager = \OC::$server->get(\OCP\App\IAppManager::class);
if ($appManager->isEnabledForUser('flz_data_protection')) {
            $context->registerEventListener(RegisterPersonalDataProvidersEvent::class, RecruitmentPrivacyProviderListener::class);
        }
        if ($appManager->isEnabledForUser('flz_data_protection')) {
            $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, RecruitmentProcessingMetadataProviderListener::class);
        }
        if ($appManager->isEnabledForUser('flz_permission_matrix')) {
            $context->registerEventListener(RegisterPermissionProvidersEvent::class, RecruitmentPermissionProviderListener::class);
            $context->registerEventListener(RegisterPermissionChangeHandlersEvent::class, RecruitmentPermissionChangeHandlerListener::class);
        }
        // Unbedingt registrieren (kein class_exists-Guard): Beim App-Boot ist der flz_organization-
        // Autoloader je nach Ladereihenfolge noch nicht aktiv, ein Guard würde den Listener
        // dauerhaft verlieren. Standalone (flz_organization fehlt) schadet die Registrierung
        // nicht — das Event wird dann nie dispatcht, der Listener prüft per instanceof.
        $context->registerEventListener(OrganizationRoleUsageQueryEvent::class, OrganizationRoleUsageQueryListener::class);

        // App-lokaler Admin-Vollzugriff (ADR 0004) kommt aus dem Kategorie-A-Bundle;
        // Tabelle und Manager-Gruppe bleiben app-lokal konfiguriert.
        $context->registerService(DbTemporaryAdminAccessRepository::class, static fn($c): DbTemporaryAdminAccessRepository => new DbTemporaryAdminAccessRepository($c->get(IDBConnection::class), 'recr_admin_access', $c->get(ILockingProvider::class)));
        $context->registerServiceAlias(TemporaryAdminAccessRepositoryInterface::class, DbTemporaryAdminAccessRepository::class);
        $context->registerService(GroupTemporaryAdminAccessManagerPolicy::class, static fn($c): GroupTemporaryAdminAccessManagerPolicy => new GroupTemporaryAdminAccessManagerPolicy($c->get(IGroupManager::class), 'Datenschutzbeauftragte'));
        $context->registerServiceAlias(TemporaryAdminAccessManagerPolicy::class, GroupTemporaryAdminAccessManagerPolicy::class);
        $context->registerServiceAlias(TemporaryAdminAccessChecker::class, TemporaryAdminAccessService::class);
        $context->registerServiceAlias(TemporaryAdminAccessManager::class, TemporaryAdminAccessService::class);
        $context->registerServiceAlias(RecruitmentPermissionSourceInterface::class, NextcloudRecruitmentPermissionSource::class);
        $context->registerServiceAlias(MailInboxStore::class, RecruitmentRepository::class);
        $context->registerServiceAlias(CandidatePoolStore::class, RecruitmentRepository::class);
        $context->registerServiceAlias(MailAttachmentStorage::class, AppDataMailAttachmentStorage::class);
        $context->registerServiceAlias(PdfTextExtractor::class, LocalPdfTextExtractor::class);
        $context->registerServiceAlias(DocumentReviewStore::class, RecruitmentRepository::class);
        $context->registerServiceAlias(DocumentFieldLinkStore::class, RecruitmentRepository::class);
        $context->registerServiceAlias(StatusMailOutboxStore::class, RecruitmentRepository::class);
        $context->registerServiceAlias(OutboundMailTransport::class, NextcloudOutboundMailTransport::class);
        $context->registerServiceAlias(InboundMailboxAdapter::class, ImapInboundMailboxAdapter::class);
    }

    public function boot(IBootContext $context): void {
    }
}
