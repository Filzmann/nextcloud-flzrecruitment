<?php

declare(strict_types=1);

namespace OCP { interface IRequest {} }
namespace OCA\FlzRecruitment\AppInfo { final class Application { public const APP_ID='flzrecruitment'; } }
namespace OCP\AppFramework { class Controller { public function __construct(string $appId,\OCP\IRequest $request){} } final class Http { public const STATUS_BAD_REQUEST=400;public const STATUS_FORBIDDEN=403;public const STATUS_INTERNAL_SERVER_ERROR=500; } }
namespace OCP\AppFramework\Http { final class JSONResponse { public function __construct(private array $data=[],private int $status=200){}public function getData():array{return $this->data;}public function getStatus():int{return $this->status;} } }
namespace OCP\AppFramework\Http\Attribute { #[\Attribute(\Attribute::TARGET_METHOD)] final class NoCSRFRequired {} #[\Attribute(\Attribute::TARGET_METHOD)] final class NoAdminRequired {} }
namespace Psr\Log { interface LoggerInterface { public function error(string $message,array $context=[]):void; } }
namespace {
    use OCA\FlzRecruitment\Controller\TemporaryAdminAccessController;
    use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessDeniedException;
    use OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
    use OCP\AppFramework\Http;

    $service=new class implements TemporaryAdminAccessManager {
        public string $mode='allowed'; public int $mutations=0;
        public function state():array { if($this->mode==='denied')throw new TemporaryAdminAccessDeniedException();return ['maxDurationMinutes'=>1440,'history'=>[]]; }
        public function activate(string $uid,int $minutes):array { if($this->mode==='invalid')throw new \InvalidArgumentException();if($this->mode==='failed')throw new \LogicException();$this->mutations++;return ['id'=>1,'targetUid'=>$uid,'grantedBy'=>'operator','startsAt'=>new \DateTimeImmutable('2026-08-25T10:00:00Z'),'endsAt'=>new \DateTimeImmutable('2026-08-25T11:00:00Z'),'revokedAt'=>null,'revokedBy'=>null]; }
        public function revoke(string $uid):bool { if($this->mode==='invalid')throw new \InvalidArgumentException();$this->mutations++;return true; }
        public function canManageGrants():bool { return true; }
        public function currentAdminNeedsGrant():bool { return false; }
    };
    $logger=new class implements Psr\Log\LoggerInterface { public array $errors=[];public function error(string $message,array $context=[]):void{$this->errors[]=$message;} };
    $controller=new TemporaryAdminAccessController(new class implements OCP\IRequest{},$service,$logger);
    foreach(['status','activate','revoke']as$method)if(count((new ReflectionMethod(TemporaryAdminAccessController::class,$method))->getAttributes(OCP\AppFramework\Http\Attribute\NoAdminRequired::class))!==1)throw new RuntimeException("{$method} muss NoAdminRequired tragen.");
    foreach(['activate','revoke']as$method)if(count((new ReflectionMethod(TemporaryAdminAccessController::class,$method))->getAttributes(OCP\AppFramework\Http\Attribute\NoCSRFRequired::class))!==0)throw new RuntimeException("{$method} darf den CSRF-Schutz nicht abschalten.");
    if($controller->status()->getData()['maxDurationMinutes']!==1440)throw new RuntimeException('Status liefert die 24-Stunden-Grenze nicht.');
    $response=$controller->activate('admin-target',60);
    if($response->getStatus()!==200||$response->getData()['grant']['targetUid']!=='admin-target'||$response->getData()['grant']['endsAt']!=='2026-08-25T11:00:00+00:00')throw new RuntimeException('Gültige Freigabe wird nicht sicher serialisiert.');
    $service->mode='invalid';$before=$service->mutations;
    if($controller->activate('admin-target',1441)->getStatus()!==Http::STATUS_BAD_REQUEST||$service->mutations!==$before)throw new RuntimeException('Ungültige Freigabe wird nicht mutationsfrei abgewiesen.');
    if($controller->revoke('ordinary')->getStatus()!==Http::STATUS_BAD_REQUEST||$service->mutations!==$before)throw new RuntimeException('Manipulierter Widerruf wird nicht mutationsfrei abgewiesen.');
    $service->mode='denied';
    if($controller->status()->getStatus()!==Http::STATUS_FORBIDDEN)throw new RuntimeException('Nicht-Admin kann den Freigabestatus lesen.');
    $service->mode='failed';
    if($controller->activate('admin-target',60)->getStatus()!==Http::STATUS_INTERNAL_SERVER_ERROR||$logger->errors===[])throw new RuntimeException('Persistenzfehler wird nicht sicher diagnostiziert.');
    echo "Filzmann Recruitment temporary admin access controller tests passed\n";
}
