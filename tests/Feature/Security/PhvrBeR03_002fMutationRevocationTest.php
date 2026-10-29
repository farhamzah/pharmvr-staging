<?php

namespace Tests\Feature\Security;

use App\Models\{User, TrainingModule, Scene, Assessment, QuestionBankItem, VrSession, VrDevice};
use App\Services\{AssessmentService, LearningReadinessService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeR03_002fMutationRevocationTest extends TestCase
{
    use RefreshDatabase;
    private User $owner;
    private TrainingModule $module;
    private Scene $scene;
    private Assessment $pretest;
    private VrSession $session;
    private ?VrDevice $device = null;
    private string $bearer;
    private string $deviceToken = 'synthetic-r03002-device';
    private string $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner=User::create(['name'=>'Synthetic mutation audit','email'=>'r03002@example.invalid','password'=>'Synthetic-only-not-live!','role'=>'student','status'=>'active']);
        $this->bearer=$this->owner->createToken('synthetic-r03002')->plainTextToken;
        $this->module=TrainingModule::create(['title'=>'Synthetic nonclinical module','slug'=>'synthetic-r03002','is_active'=>true]);
        $this->scene=Scene::create(['training_module_id'=>$this->module->id,'slug'=>$this->module->slug,'title'=>'Synthetic nonclinical scene','is_active'=>true]);
        $this->scene->steps()->create(['slug'=>'synthetic-observe','title'=>'Synthetic observation','order_index'=>1,'is_required'=>true,'max_score'=>0]);
        $this->pretest=Assessment::create(['module_id'=>$this->module->id,'type'=>'pretest','title'=>'Synthetic pretest','status'=>'active','number_of_questions_to_take'=>1,'passing_score'=>80,'time_limit_minutes'=>15]);
        $q=QuestionBankItem::create(['module_id'=>$this->module->id,'question_text'=>'Synthetic protocol: A','usage_scope'=>'both','difficulty'=>'medium','is_active'=>true]);
        foreach(['A','B'] as $i=>$key)$q->options()->create(['option_key'=>$key,'option_text'=>'Synthetic '.$key,'is_correct'=>$key==='A','sort_order'=>$i+1]);
        $service=app(AssessmentService::class);$attempt=$service->startAttempt($this->owner->id,$this->pretest);$snap=$attempt->questionSnapshots->first();
        $attempt=$service->submitAttempt($attempt,[['question_id'=>$snap->original_question_id,'option_id'=>collect($snap->options_json)->firstWhere('is_correct',false)['id']]]);
        $this->assertNotNull($attempt->completed_at);$this->assertSame(0,$attempt->score);$this->assertFalse((bool)$attempt->passed);
    }

    private function http(string $method,string $path,array $body=[],bool $bearer=true): TestResponse
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/'.$path,$body,$bearer?['Authorization'=>'Bearer '.$this->bearer]:[]);
    }

    private function start(string $channel): void
    {
        $this->channel=$channel;
        if($channel==='xr') {
            $r=$this->http('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertCreated();
        } else {
            $this->device=VrDevice::create(['user_id'=>$this->owner->id,'headset_identifier'=>'synthetic-r03002','device_token_hash'=>Hash::make($this->deviceToken),'status'=>'active','device_type'=>'meta_quest_3']);
            $r=$this->http('POST','vr/headset/sessions/start',['training_module_id'=>$this->module->id,'scene_slug'=>$this->scene->slug,'device_access_token'=>$this->deviceToken],false)->assertOk();
        }
        $this->session=VrSession::findOrFail($r->json('data.session_id'));
        $this->assertTrue(app(LearningReadinessService::class)->resumeAllowed($this->owner,$this->session));
    }

    private function mutate(string $action,?int $sessionId=null): TestResponse
    {
        $id=$sessionId??$this->session->id;$stamp=now()->toISOString();
        $method=$action==='progress'?'PUT':'POST';
        if($this->channel==='xr') {
            [$suffix,$body]=match($action) {
                'event'=>['events',['event_type'=>'synthetic_observation','event_category'=>'telemetry','timestamp'=>$stamp,'payload'=>['step_slug'=>'synthetic-observe']]],
                'step'=>['step-complete',['step_slug'=>'synthetic-observe','time_seconds'=>0]],
                'mistake'=>['mistakes',['mistake_type'=>'synthetic_warning','step_slug'=>'synthetic-observe','timestamp'=>$stamp,'severity'=>'info','penalty_points'=>0]],
                'finish'=>['finish',[]],
                'interrupt'=>['interrupt',['reason'=>'synthetic stop']],
            };
            return $this->http($method,'vr/webxr/sessions/'.$id.'/'.$suffix,$body);
        }
        [$suffix,$body]=match($action) {
            'event'=>['events',['event_type'=>'synthetic_observation','event_timestamp'=>$stamp,'event_payload'=>['step_slug'=>'synthetic-observe']]],
            'step'=>['step-complete',['step_slug'=>'synthetic-observe','time_seconds'=>0]],
            'finish'=>['complete',[]],
            'interrupt'=>['interrupt',['reason'=>'synthetic stop']],
            'progress'=>['progress',['current_step'=>'synthetic-observe','progress_percentage'=>99]],
            'quiz'=>['quiz-events',['event_type'=>'quiz_started','event_timestamp'=>$stamp,'event_payload'=>['quiz_id'=>'synthetic-not-academic']]],
            'stage'=>['stage-results',['stage_name'=>'Synthetic telemetry only','stage_score'=>0,'passed'=>false,'submitted_at'=>$stamp]],
            'hint'=>['hint-logs',['hint_type'=>'guide','trigger_reason'=>'synthetic','related_step'=>'synthetic-observe','displayed_text'=>'Synthetic placeholder','displayed_at'=>$stamp]],
            'unified_event'=>['unified-events',['category'=>'session_event','type'=>'synthetic_observation','occurred_at'=>$stamp,'payload'=>['step_slug'=>'synthetic-observe']]],
            'unified_quiz'=>['unified-events',['category'=>'quiz_event','type'=>'quiz_started','occurred_at'=>$stamp,'payload'=>['quiz_id'=>'synthetic-not-academic']]],
            'unified_stage'=>['unified-events',['category'=>'stage_result','type'=>'Synthetic telemetry only','occurred_at'=>$stamp,'payload'=>['stage_score'=>0,'passed'=>false]]],
            'unified_hint'=>['unified-events',['category'=>'reminder_event','type'=>'guide','occurred_at'=>$stamp,'payload'=>['related_step'=>'synthetic-observe','displayed_text'=>'Synthetic placeholder','trigger_reason'=>'synthetic']]],
        };
        return $this->http($method,'vr/headset/sessions/'.$id.'/'.$suffix,$body+['device_access_token'=>$this->deviceToken],false);
    }

    private function snapshot(): array
    {
        $out=[];
        foreach(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $t) {
            if($t->name==='personal_access_tokens')continue;
            $rows=DB::table($t->name)->get()->map(fn($r)=>json_encode($r))->all();sort($rows,SORT_STRING);
            $out[$t->name]=['count'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];
        }
        $out['personal_access_token_ids']=['sha256'=>hash('sha256',json_encode(DB::table('personal_access_tokens')->orderBy('id')->pluck('id')->all()))];
        return $out;
    }

    private function record(string $id,TestResponse $response,array $before,array $extra=[]): array
    {
        $after=$this->snapshot();$changed=[];foreach($before as $table=>$v)if($after[$table]!==$v)$changed[$table]=['before'=>$v,'after'=>$after[$table]];
        $text=$response->getContent();$privacy=!str_contains($text,$this->bearer)&&!str_contains($text,$this->deviceToken)&&!str_contains($text,'@example.invalid');
        $row=['id'=>$id,'channel'=>$this->channel,'http'=>$response->status(),'error_code'=>$response->json('errors.code'),'tables_checked'=>count($before)-1,'changed_tables'=>$changed,'business_unchanged'=>$before===$after,'response_private'=>$privacy]+$extra;
        $dir=getenv('PHVR_R03_002F_RECEIPTS');$this->assertNotFalse($dir);
        file_put_contents($dir.'/case-'.hash('sha256',$id).'.json',json_encode($row,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL);
        $this->assertTrue($privacy,'No credential/identity in receipt response');
        return $row;
    }

    public static function actions(): array
    {
        $out=[];foreach(['xr'=>['event','step','mistake','finish'],'quest'=>['progress','step','finish','event','quiz','stage','hint','unified_event','unified_quiz','unified_stage','unified_hint']] as $channel=>$actions)
            foreach($actions as $action)$out[$channel.'-'.$action]=[$channel,$action];
        return $out;
    }

    private function changeCondition(string $condition): void
    {
        match($condition) {
            'module_disabled'=>$this->module->update(['is_active'=>false]),
            'scene_disabled'=>$this->scene->update(['is_active'=>false]),
            'pending','suspended','inactive'=>$this->owner->update(['status'=>$condition]),
            'pretest_revoked'=>$this->pretest->update(['status'=>'inactive']),
            'role_unknown'=>$this->owner->update(['role'=>'legacy-unknown-role']),
            'snapshot_missing'=>$this->session->update(['completion_rule_snapshot'=>null,'completion_rule_hash'=>null,'completion_rule_captured_at'=>null]),
            'snapshot_invalid'=>$this->session->update(['completion_rule_hash'=>str_repeat('0',64)]),
            default=>null,
        };
        if($condition==='previous_prerequisite') {
            $previous=Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-previous','title'=>'Synthetic previous','is_active'=>true]);
            $this->scene->update(['required_previous_scene_id'=>$previous->id]);
        }
        if($condition==='foreign_user') {
            if($this->channel==='xr') {
                $other=User::create(['name'=>'Synthetic other','email'=>'other-r03002@example.invalid','password'=>'Synthetic-only!','role'=>'student','status'=>'active']);
                $this->bearer=$other->createToken('synthetic-other')->plainTextToken;
            } else {
                $other=User::create(['name'=>'Synthetic other','email'=>'other-r03002@example.invalid','password'=>'Synthetic-only!','role'=>'student','status'=>'active']);
                $this->deviceToken='synthetic-other-device';
                VrDevice::create(['user_id'=>$other->id,'headset_identifier'=>'synthetic-other','device_token_hash'=>Hash::make($this->deviceToken),'status'=>'active']);
            }
        }
        if($condition==='invalid_token'){$this->bearer='synthetic-invalid-bearer';$this->deviceToken='synthetic-invalid-device';}
    }

    public static function denials(): array
    {
        $out=[];
        foreach(self::actions() as $key=>[$channel,$action])foreach(['module_disabled','scene_disabled','pending','suspended','inactive','foreign_user','completed','snapshot_missing','snapshot_invalid','pretest_revoked','previous_prerequisite','role_unknown','invalid_token','missing_session'] as $condition)
            $out[$key.'-'.$condition]=[$channel,$action,$condition];
        return $out;
    }

    #[DataProvider('denials')]
    public function test_revoked_or_invalid_authority_must_not_accept_mutation(string $channel,string $action,string $condition): void
    {
        $this->start($channel);
        if($action==='finish'||$condition==='completed')$this->mutate('step')->assertCreated();
        if($condition==='completed')$this->mutate('finish')->assertOk();
        $this->changeCondition($condition);
        $authority=app(LearningReadinessService::class)->resumeAllowed($this->owner,$this->session);
        $current=$this->http('GET',$channel==='xr'?'vr/webxr/sessions/current':'vr/sessions/current');
        $before=$this->snapshot();$r=$this->mutate($action,$condition==='missing_session'?999999:null);
        $repeat=$condition==='completed'&&$action==='finish';
        $row=$this->record($channel.'-'.$action.'-'.$condition,$r,$before,['action'=>$action,'condition'=>$condition,'expectation'=>$repeat?'IDEMPOTENT_READ_ONLY_HISTORY':'DENY_NO_MUTATION','resume_evaluation'=>$authority,'current_http'=>$current->status(),'current_resumable'=>$current->json('data.resumable')]);
        $ok=($repeat?$r->status()===200:in_array($r->status(),[401,403,404,409,422],true))&&$row['business_unchanged'];
        $this->assertTrue($ok,'Mutation authority violation: HTTP '.$r->status().'; changed tables: '.implode(',',array_keys($row['changed_tables'])));
    }

    #[DataProvider('actions')]
    public function test_legitimate_positive_mutation_retains_contract(string $channel,string $action): void
    {
        $this->start($channel);if($action==='finish')$this->mutate('step')->assertCreated();
        $before=$this->snapshot();$r=$this->mutate($action);$row=$this->record($channel.'-'.$action.'-positive',$r,$before,['action'=>$action,'condition'=>'eligible','expectation'=>'POSITIVE_EXISTING_CONTRACT']);
        $this->assertTrue($r->isSuccessful());$this->assertNotEmpty($row['changed_tables']);
        if(in_array($action,['step','finish'],true)){$this->assertNull($r->json('data.'.($action==='finish'?'total_score':'score')));$this->assertSame('unavailable_no_validated_server_scoring_rule',$r->json('data.score_provenance'));}
    }

    #[DataProvider('channels')]
    public function test_delayed_step_replay_is_business_read_only(string $channel): void
    {
        $originalClock = \Illuminate\Support\Carbon::getTestNow();
        $clock = \Illuminate\Support\Carbon::now()->startOfSecond();
        \Illuminate\Support\Carbon::setTestNow($clock);
        try {
            $this->scene->steps()->create(['slug'=>'synthetic-second','title'=>'Synthetic second observation','order_index'=>2,'is_required'=>true,'max_score'=>0]);
            $this->start($channel);
            $initialCompletions = $this->session->stepCompletions()->count();
            $initialEvents = $this->session->events()->count();
            $first = $this->mutate('step')->assertCreated();
            $completionId = $first->json('data.completion_id');
            $this->assertNotNull($completionId);
            $this->assertSame($initialCompletions + 1, $this->session->stepCompletions()->count());
            $this->assertSame($initialEvents + 1, $this->session->events()->count());
            $this->assertSame(50, (int) $this->session->fresh()->progress_percentage);
            $before = $this->snapshot();
            $beforeRow = (array) DB::table('vr_sessions')->where('id', $this->session->id)->first();
            \Illuminate\Support\Carbon::setTestNow($clock->copy()->addSeconds(10));
            $path = 'vr/'.($channel === 'xr' ? 'webxr' : 'headset').'/sessions/'.$this->session->id.'/step-complete';
            $body = ['step_slug'=>'synthetic-observe','time_seconds'=>17];
            if ($channel === 'quest') $body['device_access_token'] = $this->deviceToken;
            $replay = $this->http('POST', $path, $body, $channel === 'xr')->assertCreated()->assertJsonPath('data.completion_id', $completionId);
            $afterRow = (array) DB::table('vr_sessions')->where('id', $this->session->id)->first();
            $changedFields = array_keys(array_filter($afterRow, fn($value, $key) => $value !== $beforeRow[$key], ARRAY_FILTER_USE_BOTH));
            $receipt = $this->record($channel.'-delayed-step-replay', $replay, $before, [
                'expectation'=>'IDEMPOTENT_BUSINESS_READ_ONLY', 'controlled_advance_seconds'=>10,
                'changed_session_fields'=>$changedFields,
                'session_row_before_sha256'=>hash('sha256', json_encode($beforeRow)),
                'session_row_after_sha256'=>hash('sha256', json_encode($afterRow)),
                'same_completion_id'=>$replay->json('data.completion_id') === $completionId,
                'completion_count_before'=>$initialCompletions + 1,
                'completion_count_after'=>$this->session->stepCompletions()->count(),
                'event_count_before'=>$initialEvents + 1,
                'event_count_after'=>$this->session->events()->count(),
            ]);
            $this->assertSame($initialCompletions + 1, $this->session->stepCompletions()->count());
            $this->assertSame($initialEvents + 1, $this->session->events()->count());
            $this->assertSame([], $changedFields, 'Replay changed session fields: '.implode(',', $changedFields));
            $this->assertTrue($receipt['business_unchanged']);
            $this->assertSame($beforeRow, $afterRow);
            $this->assertSame($first->json('data'), $replay->json('data'));

            // A genuinely new step still advances progress and activity under the same authority gate.
            \Illuminate\Support\Carbon::setTestNow($clock->copy()->addSeconds(20));
            $body['step_slug'] = 'synthetic-second';
            $second = $this->http('POST', $path, $body, $channel === 'xr')->assertCreated();
            $this->assertNotSame($completionId, $second->json('data.completion_id'));
            $this->assertSame($initialCompletions + 2, $this->session->stepCompletions()->count());
            $this->assertSame($initialEvents + 2, $this->session->events()->count());
            $fresh = $this->session->fresh();
            $this->assertSame(100, (int) $fresh->progress_percentage);
            $this->assertSame('synthetic-second', $fresh->current_step);
            $this->assertTrue($fresh->last_activity_at->equalTo($clock->copy()->addSeconds(20)));
            $this->assertNull($second->json('data.score'));
            $this->assertSame('unavailable_no_validated_server_scoring_rule', $second->json('data.score_provenance'));
        } finally {
            \Illuminate\Support\Carbon::setTestNow($originalClock);
        }
    }

    public static function channels(): array{return [['xr'],['quest']];}
    #[DataProvider('channels')]
    public function test_step_and_finish_retry_preserve_existing_evidence_and_facts(string $channel): void
    {
        $this->start($channel);$first=$this->mutate('step')->assertCreated()->json('data.completion_id');$before=$this->snapshot();
        $r=$this->mutate('step')->assertCreated()->assertJsonPath('data.completion_id',$first);$row=$this->record($channel.'-step-retry',$r,$before,['expectation'=>'IDEMPOTENT_EVIDENCE']);$this->assertTrue($row['business_unchanged']);
        $facts=$this->mutate('finish')->assertOk()->json('data');$before=$this->snapshot();$r=$this->mutate('finish')->assertOk();$this->assertSame($facts,$r->json('data'));
        $row=$this->record($channel.'-finish-retry',$r,$before,['expectation'=>'IDEMPOTENT_FINAL_FACTS']);$this->assertTrue($row['business_unchanged']);
    }

    public static function interruptions(): array
    {
        $out=[];foreach(['xr','quest'] as $channel)foreach(['eligible','module_disabled','scene_disabled','suspended','snapshot_missing','foreign_user','completed'] as $condition)$out[$channel.'-'.$condition]=[$channel,$condition];return $out;
    }
    #[DataProvider('interruptions')]
    public function test_interrupt_cleanup_policy_is_observed_not_silently_redefined(string $channel,string $condition): void
    {
        $this->start($channel);if($condition==='completed'){$this->mutate('step')->assertCreated();$this->mutate('finish')->assertOk();}$this->changeCondition($condition);
        $before=$this->snapshot();$r=$this->mutate('interrupt');$row=$this->record($channel.'-interrupt-'.$condition,$r,$before,['action'=>'interrupt','condition'=>$condition,'expectation'=>'OBSERVATION_CLEANUP_POLICY_REQUIRES_PM']);
        $this->assertLessThan(500,$r->status());
        if($r->isSuccessful())$this->assertSame(['vr_sessions'],array_keys($row['changed_tables']));else $this->assertTrue($row['business_unchanged']);
    }

    public static function boundaryCases(): array
    {
        $out=[];foreach(['xr','quest'] as $channel)foreach(['event','finish'] as $action)foreach(['account','module'] as $entity)$out[$channel.'-'.$action.'-'.$entity]=[$channel,$action,$entity];return $out;
    }
    #[DataProvider('boundaryCases')]
    public function test_revocation_between_request_guard_and_locked_mutation_is_rechecked(string $channel,string $action,string $entity): void
    {
        $this->start($channel);if($action==='finish')$this->mutate('step')->assertCreated();
        $hits=0;$afterRevocation=null;$sid=$this->session->id;$beforeRequest=$this->snapshot();
        VrSession::retrieved(function(VrSession $session)use(&$hits,&$afterRevocation,$sid,$entity){
            if($session->id!==$sid||++$hits!==2)return;
            // First retrieval is route binding; second is the service's locked read.
            if($entity==='account')DB::table('users')->where('id',$this->owner->id)->update(['status'=>'suspended']);
            else DB::table('training_modules')->where('id',$this->module->id)->update(['is_active'=>false]);
            $afterRevocation=$this->snapshot();
        });
        $r=$this->mutate($action);$this->assertNotNull($afterRevocation,'Deterministic boundary must be reached');
        if(in_array($r->status(),[401,403,409,422],true)) {
            // This same-connection fixture update rolls back with a rejected transaction.
            // Prove the entire transaction restored its entry state, then restore ONLY the
            // synthetic revocation for the original post-revocation no-mutation oracle.
            $this->assertSame($beforeRequest,$this->snapshot(),'Denied transaction must roll back every table');
            if($entity==='account')DB::table('users')->where('id',$this->owner->id)->update(['status'=>'suspended']);
            else DB::table('training_modules')->where('id',$this->module->id)->update(['is_active'=>false]);
        }
        $row=$this->record($channel.'-'.$action.'-boundary-'.$entity,$r,$afterRevocation,['expectation'=>'DENY_NO_MUTATION_AFTER_RECHECK','deterministic_interleaving_only'=>true,'native_concurrency_test'=>false,'retrieval_hits'=>$hits,'entity'=>$entity]);
        $this->assertTrue(in_array($r->status(),[401,403,409,422],true)&&$row['business_unchanged'],'Stale authorization accepted at mutation boundary');
    }

    public static function approvedCleanupAndReplay(): array
    {
        $out=[];
        foreach(['xr','quest'] as $channel)foreach(['cleanup','replay'] as $mode)
            foreach(['eligible','module_disabled','scene_disabled','pretest_revoked','previous_prerequisite','snapshot_missing','snapshot_invalid','pending','suspended','inactive','role_unknown','foreign_user','invalid_token','missing_session','closed','instructor','device_inactive','legacy_scene'] as $condition)
                $out[$channel.'-'.$mode.'-'.$condition]=[$channel,$mode,$condition];
        return $out;
    }

    public static function dependencyAmbiguities(): array
    {
        $out=[];foreach(['xr','quest'] as $channel)foreach(['explicit_module_missing','production_module_missing','duplicate_active_pretest'] as $condition)
            $out[$channel.'-'.$condition]=[$channel,$condition];return $out;
    }

    #[DataProvider('dependencyAmbiguities')]
    public function test_missing_or_ambiguous_current_dependency_denies_before_mutation(string $channel,string $condition): void
    {
        $this->start($channel);
        if($condition==='explicit_module_missing') {
            $previous=Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-unmapped-previous','title'=>'Synthetic previous','is_active'=>true]);
            $this->scene->update(['required_previous_scene_id'=>$previous->id]);
        } elseif($condition==='production_module_missing') {
            $this->scene->update(['slug'=>'gowning']); // Existing production-path predecessor hygiene is absent in this disposable fixture.
        } else {
            $before=$this->snapshot();
            try {
                $duplicate=$this->pretest->replicate();$duplicate->save();
                $this->fail('Existing unique module/type constraint must reject ambiguous assessment fixture');
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $this->assertSame($before,$this->snapshot());
                $this->assertSame(1,Assessment::where('module_id',$this->module->id)->where('type','pretest')->count());
            }
            return; // Schema rejection proof, not a claimed HTTP denial of an impossible fixture.
        }
        $before=$this->snapshot();$r=$this->mutate('event')->assertForbidden();
        $row=$this->record($channel.'-dependency-'.$condition,$r,$before,['condition'=>$condition,'expectation'=>'DENY_NO_MUTATION']);
        $this->assertTrue($row['business_unchanged']);
    }

    #[DataProvider('approvedCleanupAndReplay')]
    public function test_pm_approved_cleanup_and_historical_replay_policy(string $channel,string $mode,string $condition): void
    {
        $this->start($channel);
        $facts=null;
        if($mode==='replay'||$condition==='closed') {
            $this->mutate('step')->assertCreated();
            $facts=$this->mutate('finish')->assertOk()->json('data');
        }
        $this->changeCondition($condition);
        if($condition==='instructor')$this->owner->update(['role'=>'instructor']);
        if($condition==='device_inactive' && $this->device)$this->device->update(['status'=>'inactive']);
        if($condition==='legacy_scene')$this->session->update(['scene_id'=>null]);
        $allowed=!in_array($condition,['pending','suspended','inactive','role_unknown','foreign_user','invalid_token','missing_session'],true)
            && !($condition==='closed'&&$mode==='cleanup')
            && !($condition==='device_inactive'&&$channel==='quest');
        $before=$this->snapshot();$sessionBefore=$this->session->fresh()->getAttributes();
        $r=$this->mutate($mode==='cleanup'?'interrupt':'finish',$condition==='missing_session'?999999:null);
        $row=$this->record($channel.'-'.$mode.'-approved-'.$condition,$r,$before,[
            'action'=>$mode,'condition'=>$condition,'expectation'=>$allowed?($mode==='cleanup'?'APPROVED_STATUS_ONLY_CLEANUP':'IDEMPOTENT_HISTORY_AFTER_REVOCATION'):'DENY_NO_MUTATION',
        ]);
        if(!$allowed) {
            $this->assertContains($r->status(),[401,403,404,422]);
            $this->assertTrue($row['business_unchanged']);
            return;
        }
        $r->assertOk();
        if($mode==='replay') {
            $this->assertSame($facts,$r->json('data'));
            $this->assertTrue($row['business_unchanged']);
            $this->assertSame($sessionBefore,$this->session->fresh()->getAttributes());
        } else {
            $this->assertSame(['vr_sessions'],array_keys($row['changed_tables']));
            $sessionAfter=$this->session->fresh()->getAttributes();
            $this->assertSame('interrupted',$sessionAfter['session_status']);
            foreach($sessionBefore as $key=>$value)if(!in_array($key,['session_status','interrupted_at','summary_json','last_activity_at','updated_at'],true))
                $this->assertSame($value,$sessionAfter[$key],$key.' must remain unchanged');
            $oldSummary=json_decode($sessionBefore['summary_json']??'{}',true);
            $newSummary=json_decode($sessionAfter['summary_json']??'{}',true);unset($newSummary['interrupt']);unset($oldSummary['interrupt']);
            $this->assertSame($oldSummary,$newSummary);
        }
    }

    public static function aiPaths(): array{return [['hint'],['reminder'],['feedback']];}
    #[DataProvider('aiPaths')]
    public function test_anonymous_ai_route_cannot_mutate_another_session(string $kind): void
    {
        $this->start('xr');
        // Stub only the external text provider. Router, controller, service and DB remain real.
        $this->app->instance(\App\Services\Ai\Providers\AiProviderInterface::class,new class implements \App\Services\Ai\Providers\AiProviderInterface {
            public function generateResponse(array $messages,array $options=[]): \App\Services\Ai\Dto\AiResponse {return new \App\Services\Ai\Dto\AiResponse('Synthetic nonclinical placeholder','assistant',['provider'=>'offline-stub','model'=>'none']);}
        });
        $body=['session_id'=>$this->session->id,'recent_events'=>[['event_type'=>'synthetic']],'topic'=>'synthetic','event_type'=>'synthetic','event'=>['event_type'=>'synthetic']];
        $before=$this->snapshot();$r=$this->http('POST','vr/ai/'.$kind,$body,false);
        $row=$this->record('ai-'.$kind.'-anonymous',$r,$before,['action'=>'ai-'.$kind,'condition'=>'anonymous','expectation'=>'DENY_NO_MUTATION','external_provider_only_stubbed'=>true]);
        $this->assertTrue(in_array($r->status(),[401,403],true)&&$row['business_unchanged'],'Anonymous AI session mutation accepted');
    }
}
