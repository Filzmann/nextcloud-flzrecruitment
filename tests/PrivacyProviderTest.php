<?php
declare(strict_types=1);

namespace OCP\EventDispatcher { class Event { public function __construct() {} } interface IEventListener { public function handle(Event $event): void; } }
namespace OCA\FlzRecruitment\AppInfo { final class Application { public const APP_ID='flzrecruitment'; } }
namespace OCA\FlzRecruitment\Repository {
    class RecruitmentRepository {
        public function __construct(private bool $unknownKind = false)
        {
        }
        public function personalDataForNextcloudUid(string $uid,int $limit):array {
            if($uid!=='self')return [];
            if ($this->unknownKind)
            {
                return [['kind' => 'unknown', 'id' => 99, 'occurred_at' => '2026-08-11 12:00:00']];
            }
            return [
                ['kind'=>'application_assignment','id'=>1,'application_id'=>1,'status'=>'received','occurred_at'=>'2026-08-01 08:00:00'],
                ['kind'=>'job_responsibility','id'=>2,'label'=>'Assistenz','occurred_at'=>'2026-08-01 09:00:00'],
                ['kind'=>'status_change','id'=>3,'application_id'=>1,'action'=>'received → interview','occurred_at'=>'2026-08-02 10:00:00'],
                ['kind'=>'interview','id'=>4,'application_id'=>1,'status'=>'completed','occurred_at'=>'2026-08-03 11:00:00'],
                ['kind'=>'permission_audit','id'=>5,'application_id'=>1,'action'=>'access_granted','role'=>'subject','occurred_at'=>'2026-08-04 12:00:00'],
                ['kind'=>'bq_run','id'=>6,'label'=>'BQ 08/26','occurred_at'=>'2026-08-05 13:00:00'],
                ['kind'=>'bq_assignment','id'=>7,'application_id'=>1,'action'=>'suitable','occurred_at'=>'2026-08-06 14:00:00'],
                ['kind'=>'message_audit','id'=>8,'action'=>'new → assigned','occurred_at'=>'2026-08-07 15:00:00'],
                ['kind'=>'document_comment','id'=>9,'action'=>'Kommentar gespeichert','occurred_at'=>'2026-08-08 16:00:00'],
                ['kind'=>'document_field_link','id'=>10,'action'=>'Feldnachweis gespeichert','occurred_at'=>'2026-08-09 17:00:00'],
                ['kind'=>'mail_template','id'=>11,'label'=>'Absage','occurred_at'=>'2026-08-10 08:00:00'],
                ['kind'=>'mail_template_revision','id'=>12,'occurred_at'=>'2026-08-10 08:05:00'],
                ['kind'=>'mail_text_block','id'=>13,'label'=>'Rückfragen','occurred_at'=>'2026-08-10 08:10:00'],
                ['kind'=>'status_mail_rule','id'=>14,'action'=>'received → rejected','occurred_at'=>'2026-08-10 08:15:00'],
                ['kind'=>'mail_draft','id'=>15,'application_id'=>1,'status'=>'approved','occurred_at'=>'2026-08-10 08:20:00'],
                ['kind'=>'candidate_pool_entry','id'=>16,'status'=>'active','occurred_at'=>'2026-08-11 08:00:00'],
                ['kind'=>'candidate_pool_consent','id'=>17,'action'=>'renewed','occurred_at'=>'2026-08-11 09:00:00'],
                ['kind'=>'candidate_pool_match','id'=>18,'status'=>'pending','occurred_at'=>'2026-08-11 10:00:00'],
            ];
        }
    }
    class TemporaryAdminAccessRepository implements \OCA\FlzRecruitment\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface { public array $items=[]; public function historyForUid(string $uid,int $limit):array{return array_slice(array_values(array_filter($this->items,static fn(array $item):bool=>in_array($uid,[$item['targetUid'],$item['grantedBy'],$item['revokedBy']],true))),0,$limit);} public function replaceActive(string $targetUid,string $grantedBy,\DateTimeImmutable $startsAt,\DateTimeImmutable $endsAt):array{return [];} public function revokeActive(string $targetUid,string $revokedBy,\DateTimeImmutable $revokedAt):bool{return false;} public function activeFor(string $targetUid,\DateTimeImmutable $at):?array{return null;} public function history():array{return $this->items;} }
}
namespace {
    use OCA\FlzDataProtection\PublicApi\V1\DataSubjectRef; use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest; use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
    use OCA\FlzRecruitment\Privacy\RecruitmentPersonalDataProvider; use OCA\FlzRecruitment\Privacy\RecruitmentPrivacyProviderListener; use OCA\FlzRecruitment\Repository\RecruitmentRepository; use OCA\FlzRecruitment\Repository\TemporaryAdminAccessRepository;
    $adminAccess=new TemporaryAdminAccessRepository();$adminAccess->items=[['id'=>21,'targetUid'=>'other-admin','grantedBy'=>'self','startsAt'=>new DateTimeImmutable('2026-08-12T08:00:00+00:00'),'endsAt'=>new DateTimeImmutable('2026-08-12T12:00:00+00:00'),'revokedAt'=>new DateTimeImmutable('2026-08-12T10:00:00+00:00'),'revokedBy'=>'self']];
    $provider=new RecruitmentPersonalDataProvider(new RecruitmentRepository(),$adminAccess);
    $descriptor=$provider->descriptor();if($descriptor->appId()!=='flzrecruitment'||$descriptor->contractVersion()!=='1.0'||!$descriptor->supportsSubjectType('nextcloud-user'))throw new RuntimeException('Recruitment-Provider beschreibt den Standalone-V1-Vertrag nicht korrekt.');
    $subject=new DataSubjectRef('nextcloud-user','self');
    $report=$provider->collect(new PersonalDataRequest($subject,'de','access-report',50,[]));
    $items=array_map(static fn($item)=>[
        'categoryId'=>$item->categoryId(),'categoryLabel'=>$item->categoryLabel(),'reference'=>$item->reference(),
        'summary'=>$item->summary(),'purpose'=>$item->purpose(),'source'=>$item->source(),
        'recipientCategories'=>$item->recipientCategories(),'retention'=>$item->retention(),
        'thirdCountryTransfer'=>$item->thirdCountryTransfer(),'automatedDecision'=>$item->automatedDecision(),
        'thirdPartyContentNotice'=>$item->thirdPartyContentNotice(),'attributes'=>$item->attributes(),
    ],$report->entries());
    $types=array_column($items,'categoryLabel');
    foreach(['Bewerbungszuständigkeit','Stellenverantwortung','Statusänderung','Interviewbearbeitung','Berechtigungsnachweis','BQ-Durchlauf','BQ-Bearbeitung','Posteingangsaktivität','Dokumentkommentar','Dokumentfeld-Verknüpfung','Mailvorlage','Mailvorlagenrevision','Mailtextblock','Statusmail-Regel','Statusmail-Entwurf','Zeitlich begrenzter Admin-Vollzugriff'] as $type)if(!in_array($type,$types,true))throw new RuntimeException('Recruitment-Datenklasse fehlt: '.$type);
    $encoded=json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    foreach(['01.08.26, 08:00 Uhr','09.08.26, 17:00 Uhr','Abgeschlossen','Bewerbungsnummer','Freigebende berechtigte Person','Widerrufende berechtigte Person','App-lokale Freigabesteuerung in Filzmann Recruitment'] as $expected)if(!str_contains($encoded,$expected))throw new RuntimeException('Menschenlesbare Recruitment-Angabe fehlt: '.$expected);
    foreach(['given_name','family_name','email','phone','answers_json','body_text','selected_text','evaluation_note','original_recipient','delivery_recipient','private@example.invalid','Andere Person','other-admin'] as $forbidden)if(str_contains($encoded,$forbidden))throw new RuntimeException('Recruitment-Auskunft enthält Bewerber- oder technische Inhalte: '.$forbidden);
    if($report->status()!=='complete'||$items[0]['recipientCategories']===[])throw new RuntimeException('Recruitment-Vollständigkeit oder Verarbeitungsangaben fehlen.');
    $catalog = (new \OCA\FlzRecruitment\Privacy\RecruitmentProcessingMetadataProvider())->catalog()->toArray();
    $policies = array_column($catalog['processings'], null, 'processing_id');
    $processingByCategory = [
        'application_assignment' => 'application_case_management',
        'job_responsibility' => 'application_case_management',
        'status_change' => 'application_case_management',
        'permission_audit' => 'application_case_management',
        'interview' => 'interview_and_basis_qualification',
        'bq_run' => 'interview_and_basis_qualification',
        'bq_assignment' => 'interview_and_basis_qualification',
        'message_audit' => 'recruitment_inbox_and_documents',
        'document_comment' => 'recruitment_inbox_and_documents',
        'document_field_link' => 'recruitment_inbox_and_documents',
        'mail_template' => 'status_mail_communication',
        'mail_template_revision' => 'status_mail_communication',
        'mail_text_block' => 'status_mail_communication',
        'status_mail_rule' => 'status_mail_communication',
        'mail_draft' => 'status_mail_communication',
        'candidate_pool_entry' => 'candidate_pool_management',
        'candidate_pool_consent' => 'candidate_pool_management',
        'candidate_pool_match' => 'candidate_pool_management',
        'admin-access' => 'temporary_admin_full_access',
    ];
    foreach ($items as $item)
    {
        $processing = $policies[$processingByCategory[$item['categoryId']]];
        $retention = $processing['retention'];
        foreach ([$retention['trigger'], $retention['duration_or_deadline'], ...$retention['conditions_or_holds']] as $expected)
        {
            if (!str_contains($item['retention'], $expected))
            {
                throw new RuntimeException('Die ausgegebene Retention folgt nicht dem Processing-Katalog: ' . $item['categoryId']);
            }
        }
        if ($item['recipientCategories'] !== $processing['access_roles'])
        {
            throw new RuntimeException('Die ausgegebenen Zugriffskategorien folgen nicht dem Processing-Katalog: ' . $item['categoryId']);
        }
        if (str_contains($item['retention'], 'eine ausführende Löschfrist ist noch nicht festgelegt'))
        {
            throw new RuntimeException('Die Auskunft behauptet trotz beschlossener Policy eine fehlende Löschfrist.');
        }
    }
    $foreign=$provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user','foreign'),'de','access-report',50,[]));if($foreign->status()!=='not_applicable'||$foreign->entries()!==[])throw new RuntimeException('Fremde interne Daten werden ausgegeben.');
    $unknownProvider = new RecruitmentPersonalDataProvider(new RecruitmentRepository(true), new TemporaryAdminAccessRepository());
    try
    {
        $unknownProvider->collect(new PersonalDataRequest($subject, 'de', 'access-report', 50, []));
        throw new RuntimeException('Eine unbekannte Datenklasse erhält eine erfundene Retention- oder Zugriffspolicy.');
    }
    catch (DomainException)
    {
    }
    $unsupported=$provider->collect(new PersonalDataRequest(new DataSubjectRef('external-applicant','self'),'de','access-report',50,[]));if($unsupported->status()!=='not_applicable'||$unsupported->entries()!==[])throw new RuntimeException('Ein nicht unterstützter Subject-Typ erhält interne Recruitment-Daten.');
    if($provider->collect(new PersonalDataRequest($subject,'de','access-report',1,[]))->status()!=='partial')throw new RuntimeException('Ein begrenzter Recruitment-Bericht behauptet Vollständigkeit.');
    try{$provider->collect((new PersonalDataRequest($subject,'de','access-report',50,['flzrecruitment'=>'opaque']))->forProvider('flzrecruitment',50));throw new RuntimeException('Ein unbekannter Provider-Cursor wurde akzeptiert.');}catch(InvalidArgumentException){}
    $registry=new RegisterPersonalDataProvidersEvent();(new RecruitmentPrivacyProviderListener($provider))->handle($registry);if(array_keys($registry->providers())!==['flzrecruitment'])throw new RuntimeException('Recruitment-Provider ist nicht registriert.');
    $bootstrap=file_get_contents(__DIR__.'/../lib/AppInfo/Application.php');if($bootstrap===false||!str_contains($bootstrap,'registerEventListener(RegisterPersonalDataProvidersEvent::class, RecruitmentPrivacyProviderListener::class)')||str_contains($bootstrap,'PersonalDataProviderRegistryEvent'))throw new RuntimeException('Recruitment-Provider fehlt am exklusiven Standalone-V1-Bootstrap.');
    echo "Filzmann Recruitment privacy provider test passed\n";
}
