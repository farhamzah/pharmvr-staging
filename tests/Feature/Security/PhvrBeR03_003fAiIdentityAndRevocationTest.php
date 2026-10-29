<?php

namespace Tests\Feature\Security;

use App\Models\{User, TrainingModule, Scene, Assessment, QuestionBankItem, VrSession, VrDevice, AiUsageLog, VrAiInteraction};
use App\Services\{AssessmentService, VrSessionIntegrityService};
use App\Services\Ai\Providers\AiProviderInterface;
use App\Services\Ai\Dto\AiResponse;
use Illuminate\Support\Facades\{DB, Event};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeR03_003fAiIdentityAndRevocationTest extends TestCase
{
    // No encompassing test transaction: provider must observe transactionLevel() === 0.
    private User $owner;
    private TrainingModule $module;
    private Scene $scene;
    private VrSession $session;
    private Assessment $pretest;
    private string $bearer;
    private object $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(0, (int) DB::scalar("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"));
        // Fresh application/connection per test; only real migration up(), never irreversible down().
        $this->artisan('migrate', ['--force'=>true])->assertExitCode(0);
        config(['app.debug' => true]); // Even debug must not reveal provider/SQL payload on this API.
        $this->owner=User::factory()->create(['name'=>'Synthetic G2','email'=>'g2@example.invalid','role'=>'student','status'=>'active','can_bypass_prerequisites'=>false]);
        $this->bearer=$this->owner->createToken('synthetic-g2')->plainTextToken;
        $this->module=TrainingModule::factory()->create(['slug'=>'synthetic-g2','is_active'=>true]);
        $this->scene=Scene::create(['training_module_id'=>$this->module->id,'slug'=>$this->module->slug,'title'=>'Synthetic G2','is_active'=>true]);
        $this->scene->steps()->create(['slug'=>'synthetic-step','title'=>'Synthetic','is_required'=>true]);
        $this->pretest=Assessment::create(['module_id'=>$this->module->id,'type'=>'pretest','title'=>'Synthetic','status'=>'active','number_of_questions_to_take'=>1,'passing_score'=>80,'time_limit_minutes'=>15]);
        $q=QuestionBankItem::create(['module_id'=>$this->module->id,'question_text'=>'Synthetic A','usage_scope'=>'both','difficulty'=>'medium','is_active'=>true]);
        foreach(['A','B'] as $i=>$k)$q->options()->create(['option_key'=>$k,'option_text'=>$k,'is_correct'=>$k==='A','sort_order'=>$i+1]);
        $service=app(AssessmentService::class);$a=$service->startAttempt($this->owner->id,$this->pretest);$s=$a->questionSnapshots->first();
        $a=$service->submitAttempt($a,[['question_id'=>$s->original_question_id,'option_id'=>collect($s->options_json)->firstWhere('is_correct',false)['id']]]);
        $this->assertNotNull($a->completed_at);$this->assertSame(0,$a->score);$this->assertFalse((bool)$a->passed);
        $this->session=VrSession::create(app(VrSessionIntegrityService::class)->captureRule($this->scene)+['user_id'=>$this->owner->id,'training_module_id'=>$this->module->id,'scene_id'=>$this->scene->id,'platform'=>'webxr','session_status'=>'playing','started_at'=>now()]);
        $this->provider=new class implements AiProviderInterface {
            public int $calls=0;public mixed $hook=null;public array $transactionLevels=[];
            public function generateResponse(array $messages,array $options=[]): AiResponse {
                $this->calls++;$this->transactionLevels[]=DB::transactionLevel();
                if($this->hook)($this->hook)();
                return new AiResponse('Synthetic nonclinical guidance','assistant',['provider'=>'stub','model'=>'offline','tokens'=>['prompt'=>1,'completion'=>1,'total'=>2]]);
            }
        };
        $this->app->instance(AiProviderInterface::class,$this->provider);
    }

    public static function actions(): array {return [['hint'],['reminder'],['feedback']];}
    public function test_declared_sixty_request_throttle_is_effective_for_ai_group(): void {
        for($i=0;$i<60;$i++)$this->requestAi(['hint','reminder','feedback'][$i%3],$this->bearer)->assertOk();
        $before=$this->snapshot();$r=$this->requestAi('hint',$this->bearer)->assertStatus(429);
        $this->assertSame(60,$this->provider->calls);$this->record('throttle',$r,$before);
    }
    private function requestAi(string $action,?string $token=null,?int $id=null) {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->postJson('/api/v1/vr/ai/'.$action,['session_id'=>$id??$this->session->id,'recent_events'=>[['event_type'=>'synthetic']],'topic'=>'synthetic','event_type'=>'synthetic','event'=>['synthetic'=>true]],$token===null?[]:['Authorization'=>'Bearer '.$token]);
    }
    private function snapshot(): array {
        $result=[];
        foreach(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $t){
            $rows=DB::table($t->name)->get()->map(function($r) use($t){$v=(array)$r;if($t->name==='personal_access_tokens')unset($v['last_used_at'],$v['updated_at']);return json_encode($v);})->all();sort($rows,SORT_STRING);
            $result[$t->name]=hash('sha256',json_encode($rows));
        }return $result;
    }
    private function record(string $case,$response,array $before,array $allowed=[]): void {
        $after=$this->snapshot();$changed=array_keys(array_filter($after,fn($v,$k)=>$v!==$before[$k],ARRAY_FILTER_USE_BOTH));
        sort($changed);sort($allowed);$this->assertSame($allowed,$changed);
        foreach([$this->bearer,'g2@example.invalid','PRIVATE-G2','SQLSTATE'] as $private)$this->assertStringNotContainsString($private,$response->getContent());
        $dir=getenv('PHVR_R03_003F_RECEIPTS');$this->assertNotFalse($dir);
        file_put_contents($dir.'/g2-'.hash('sha256',$case).'.json',json_encode(['case'=>$case,'http'=>$response->status(),'provider_calls'=>$this->provider->calls,'provider_transaction_levels'=>$this->provider->transactionLevels,'table_count'=>count($before),'changed_tables'=>$changed,'before'=>$before,'after'=>$after],JSON_PRETTY_PRINT));
    }
    #[DataProvider('actions')]
    public function test_valid_owner_and_completed_failed_pretest_can_obtain_guidance(string $action): void {
        $before=$this->snapshot();$r=$this->requestAi($action,$this->bearer)->assertOk()->assertJsonPath('data.mode',$action);
        $this->assertSame(1,$this->provider->calls);$this->assertSame([0],$this->provider->transactionLevels);
        $this->assertDatabaseCount('vr_ai_interactions',1);$this->assertDatabaseCount('ai_usage_logs',1);
        $this->assertDatabaseHas('ai_usage_logs',['user_id'=>$this->owner->id,'vr_session_id'=>$this->session->id,'source_id'=>$r->json('data.interaction_id'),'interaction_type'=>'vr_'.$action]);
        $this->record('positive/'.$action,$r,$before,['vr_ai_interactions','ai_usage_logs']);
    }
    public static function denials(): array {
        $out=[];foreach(['hint','reminder','feedback'] as $action)foreach(['anonymous','malformed','revoked','expired','pending','suspended','inactive','unknown_role','instructor','bypass','foreign','device','quest','null_scene','missing_session','completed','interrupted','module','scene','pretest','canonical_predecessor','explicit_predecessor','missing_snapshot','corrupt_snapshot'] as $case)$out[$action.'/'.$case]=[$action,$case];return $out;
    }
    private function revoke(string $case): void {
        match($case){
            'pending','suspended','inactive'=>$this->owner->update(['status'=>$case]),
            'unknown_role'=>$this->owner->update(['role'=>'unknown']),
            'instructor'=>$this->owner->update(['role'=>'instructor']),
            'bypass'=>$this->owner->update(['can_bypass_prerequisites'=>true]),
            'module'=>$this->module->update(['is_active'=>false]),'scene'=>$this->scene->update(['is_active'=>false]),
            'pretest'=>DB::table('assessment_attempts')->where('assessment_id',$this->pretest->id)->delete(),
            'completed','interrupted'=>$this->session->update(['session_status'=>$case]),
            'null_scene'=>$this->session->update(['scene_id'=>null]),
            'quest'=>$this->session->update(['platform'=>'quest']),
            'device'=>$this->session->update(['device_id'=>VrDevice::factory()->create()->id]),
            'foreign'=>$this->session->update(['user_id'=>User::factory()->create()->id]),
            'canonical_predecessor'=>$this->scene->update(['slug'=>'warehouse']),
            'explicit_predecessor'=>$this->scene->update(['required_previous_scene_id'=>Scene::create(['training_module_id'=>TrainingModule::factory()->create()->id,'slug'=>'synthetic-prev','title'=>'Synthetic predecessor','is_active'=>true])->id]),
            'missing_snapshot'=>$this->session->update(['completion_rule_snapshot'=>null]),
            'corrupt_snapshot'=>$this->session->update(['completion_rule_hash'=>str_repeat('0',64)]),
            'revoked'=>$this->owner->tokens()->delete(),'expired'=>$this->owner->tokens()->update(['expires_at'=>now()->subMinute()]),
            default=>null,
        };
    }
    #[DataProvider('denials')]
    public function test_ineligible_requests_never_call_provider_or_write(string $action,string $case): void {
        $this->revoke($case);$before=$this->snapshot();$token=match($case){'anonymous'=>null,'malformed'=>'invalid',default=>$this->bearer};
        $r=$this->requestAi($action,$token,$case==='missing_session'?999999:null);
        $r->assertStatus(in_array($case,['anonymous','malformed','revoked','expired'],true)?401:403);
        $this->assertSame(0,$this->provider->calls);$this->record('denied/'.$action.'/'.$case,$r,$before);
    }
    public static function boundaries(): array {
        $out=[];foreach(['hint','reminder','feedback'] as $a)foreach(['suspended','module','scene','pretest','completed','foreign','corrupt_snapshot','revoked','expired'] as $c)$out[$a.'/'.$c]=[$a,$c];return $out;
    }
    #[DataProvider('boundaries')]
    public function test_revocation_during_provider_discards_result(string $action,string $case): void {
        $afterRevoke=null;$this->provider->hook=function()use($case,&$afterRevoke){$this->revoke($case);$afterRevoke=$this->snapshot();};
        $r=$this->requestAi($action,$this->bearer)->assertStatus(in_array($case,['revoked','expired'],true)?401:403);
        $this->assertSame(1,$this->provider->calls);$this->assertSame([0],$this->provider->transactionLevels);
        $this->record('boundary/'.$action.'/'.$case,$r,$afterRevoke);
    }
    public static function failures(): array { $out=[];foreach(['hint','reminder','feedback'] as $a)foreach(['provider','interaction','usage'] as $c)$out[$a.'/'.$c]=[$a,$c];return $out; }
    #[DataProvider('actions')]
    public function test_initial_session_lookup_failure_is_private(string $action): void {
        Event::listen('eloquent.retrieved: '.VrSession::class,fn()=>throw new \RuntimeException('PRIVATE-G2 query parameters'));
        $before=$this->snapshot();$r=$this->requestAi($action,$this->bearer)->assertStatus(500);
        $this->assertSame(0,$this->provider->calls);$this->record('lookup-error/'.$action,$r,$before);
    }
    #[DataProvider('actions')]
    public function test_enclosing_transaction_never_calls_provider(string $action): void {
        $before=$this->snapshot();DB::beginTransaction();
        try {$r=$this->requestAi($action,$this->bearer)->assertStatus(503);$this->assertSame(0,$this->provider->calls);}
        finally {DB::rollBack();}
        $this->record('outer-transaction/'.$action,$r,$before);
    }
    #[DataProvider('actions')]
    public function test_missing_session_input_is_validation_denial(string $action): void {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');$before=$this->snapshot();
        $r=$this->postJson('/api/v1/vr/ai/'.$action,['session_id'=>null],['Authorization'=>'Bearer '.$this->bearer])->assertStatus(422);
        $this->assertSame(0,$this->provider->calls);$this->record('invalid-input/'.$action,$r,$before);
    }
    #[DataProvider('failures')]
    public function test_provider_and_insertion_failures_leave_no_partial_writes(string $action,string $failure): void {
        if($failure==='provider')$this->provider->hook=fn()=>throw new \RuntimeException('PRIVATE-G2 provider payload');
        else Event::listen('eloquent.creating: '.($failure==='usage'?AiUsageLog::class:VrAiInteraction::class),fn()=>throw new \RuntimeException('PRIVATE-G2 SQL parameters'));
        $before=$this->snapshot();$r=$this->requestAi($action,$this->bearer)->assertStatus($failure==='provider'?503:500);
        $this->assertSame(1,$this->provider->calls);$this->assertSame(0,DB::transactionLevel());$this->record('rollback/'.$action.'/'.$failure,$r,$before);
    }
}
