<?php

namespace Tests\Feature\Security;

use App\Models\{Assessment, AssessmentAttempt, EducationContent, QuestionBankItem, QuestionBankOption, Scene, TrainingModule, User, VrDevice, VrSession};
use App\Services\LearningReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeR03_001fStartResumeConsistencyTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private TrainingModule $module;
    private Scene $scene;
    private Assessment $pretest;
    private QuestionBankItem $question;
    private QuestionBankOption $wrong;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = User::create(['name'=>'Synthetic R03','email'=>'r03@example.invalid','password'=>'Synthetic-R03-only!','role'=>'student','status'=>'active']);
        $this->token = $this->student->createToken('synthetic-test')->plainTextToken;
        $this->module = TrainingModule::create(['title'=>'Synthetic technical module','slug'=>'synthetic-r03','is_active'=>true]);
        $this->scene = Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-r03','title'=>'Synthetic technical scene','is_active'=>true]);
        $this->scene->steps()->create(['slug'=>'synthetic-observe','title'=>'Synthetic observation','is_required'=>true,'max_score'=>0]);
        $this->pretest = Assessment::create(['module_id'=>$this->module->id,'type'=>'pretest','title'=>'Synthetic pretest','status'=>'active','number_of_questions_to_take'=>1,'passing_score'=>80,'time_limit_minutes'=>15,'randomize_questions'=>false,'randomize_options'=>false]);
        $this->question = QuestionBankItem::create(['module_id'=>$this->module->id,'question_text'=>'Synthetic protocol: A','usage_scope'=>'both','difficulty'=>'medium','is_active'=>true]);
        foreach (['A','B'] as $i=>$key) {
            $o=QuestionBankOption::create(['question_bank_item_id'=>$this->question->id,'option_key'=>$key,'option_text'=>'Synthetic '.$key,'is_correct'=>$key==='A','sort_order'=>$i+1]);
            if ($key==='B') $this->wrong=$o;
        }
    }

    private function requestAs(string $method,string $path,array $body=[],?string $token=null): TestResponse
    {
        $this->app['auth']->forgetGuards();$this->app['auth']->shouldUse('web');
        return $this->json($method,'/api/v1/'.$path,$body,$token===null?[]:['Authorization'=>'Bearer '.$token]);
    }
    private function api(string $method,string $path,array $body=[]): TestResponse {return $this->requestAs($method,$path,$body,$this->token);}
    private function start(bool $completePretest=true): VrSession
    {
        if ($completePretest) {
            $id=$this->api('POST','assessments/'.$this->pretest->id.'/start')->assertOk()->json('data.id');
            $this->api('POST','assessment-attempts/'.$id.'/submit',['answers'=>[['question_id'=>$this->question->id,'option_id'=>$this->wrong->id]]])->assertOk();
            $attempt=AssessmentAttempt::findOrFail($id);
            $this->assertNotNull($attempt->completed_at);$this->assertSame(0,(int)$attempt->passed);$this->assertSame(0,(int)$attempt->score);
        }
        $id=$this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertCreated()->json('data.session_id');
        return VrSession::findOrFail($id);
    }
    private function state(): array
    {
        $out=[];
        foreach(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $t) {
            if($t->name==='personal_access_tokens')continue; // Sanctum last_used_at is observational.
            $rows=DB::table($t->name)->get()->map(fn($x)=>json_encode($x))->all();sort($rows,SORT_STRING);$out[$t->name]=hash('sha256',json_encode($rows));
        }
        $out['bearer_ids']=DB::table('personal_access_tokens')->orderBy('id')->pluck('id')->all();return $out;
    }
    public function test_module_deactivation_preserves_current_metadata_but_denies_resume(): void
    {
        $s=$this->start();$this->module->update(['is_active'=>false]);$before=$this->state();
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertForbidden();
        $this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.session_id',$s->id)->assertJsonPath('data.status','playing')->assertJsonPath('data.resumable',false);
        $this->assertSame($before,$this->state());
    }
    public static function readinessPaths(): array {return [['modules/synthetic-r03/readiness'],['vr/modules/synthetic-r03/launch-readiness'],['vr/scenes/synthetic-r03/readiness']];}
    #[DataProvider('readinessPaths')]
    public function test_disabled_module_has_no_readiness_launch_affordance(string $path): void
    {
        $this->start();$this->module->update(['is_active'=>false]);$before=$this->state();
        $this->api('GET',$path)->assertOk()->assertJsonPath('data.can_launch_vr',false)->assertJsonPath('data.eligible_to_launch',false)->assertJsonPath('data.next_action','locked')->assertJsonPath('data.recommended_next_route',null);
        $this->assertSame($before,$this->state());
    }
    public function test_completed_pretest_recommendation_respects_disabled_module(): void
    {
        $this->start();$this->module->update(['is_active'=>false]);$before=$this->state();
        $r=app(LearningReadinessService::class)->recommendationAfterCompletedPretest($this->student,$this->module);
        $this->assertNull($r['route']);$this->assertSame($before,$this->state());
    }
    public function test_positive_resume_is_independent_of_second_start_conflict(): void
    {
        $s=$this->start();$before=$this->state();
        $this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.resumable',true);
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertOk()->assertJsonPath('data.session_id',$s->id);
        $this->api('GET','modules/synthetic-r03/readiness')->assertJsonPath('data.pretest_completed',true)->assertJsonPath('data.pretest_passed',false)->assertJsonPath('data.can_launch_vr',false)->assertJsonPath('data.next_action','continue_vr');
        $this->assertSame($before,$this->state());
        $other=Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-second','title'=>'Synthetic second','is_active'=>true]);
        $before=$this->state();$this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$other->slug])->assertStatus(409);
        $this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.resumable',true)->assertJsonPath('data.session_id',$s->id);$this->assertSame($before,$this->state());
    }
    public static function inactiveStatuses(): array {return [['pending'],['suspended'],['inactive']];}
    #[DataProvider('inactiveStatuses')]
    public function test_inactive_account_cannot_get_resume_authority(string $status): void
    {
        $this->start();$this->student->update(['status'=>$status]);$before=$this->state();
        foreach(['vr/webxr/sessions/current','modules/synthetic-r03/readiness'] as $p)$this->api('GET',$p)->assertForbidden();
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertForbidden();$this->assertSame($before,$this->state());
    }
    public function test_unauthenticated_revoked_and_foreign_tokens_do_not_expose_resume(): void
    {
        $s=$this->start();$u=User::create(['name'=>'Synthetic other','email'=>'other-r03@example.invalid','password'=>'Synthetic-only!','role'=>'student','status'=>'active']);$other=$u->createToken('synthetic-other')->plainTextToken;
        $before=$this->state();$this->requestAs('GET','vr/webxr/sessions/current')->assertUnauthorized();$this->requestAs('GET','vr/webxr/sessions/current',[],'invalid')->assertUnauthorized();
        $this->requestAs('GET','vr/webxr/sessions/current',[],$other)->assertOk()->assertJsonPath('data',null);$this->requestAs('GET','vr/webxr/sessions/'.$s->id,[],$other)->assertForbidden();$this->api('GET','vr/webxr/sessions/999999')->assertNotFound();$this->assertSame($before,$this->state());
        $this->api('POST','auth/logout')->assertOk();$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertUnauthorized();$this->assertSame($before,$this->state());
    }
    public static function finalStatuses(): array {return [['completed'],['interrupted'],['failed']];}
    #[DataProvider('finalStatuses')]
    public function test_nonactive_session_is_not_a_resume_grant(string $status): void
    {
        $s=$this->start();$s->update(['session_status'=>$status]);$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data',null);$this->assertSame($before,$this->state());
    }
    public function test_unknown_missing_snapshot_denies_current_and_readiness_without_backfill(): void
    {
        $s=$this->start();$s->update(['completion_rule_snapshot'=>null,'completion_rule_hash'=>null,'completion_rule_captured_at'=>null]);$before=$this->state();
        $this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.resumable',false);
        $this->api('GET','modules/synthetic-r03/readiness')->assertOk()->assertJsonPath('data.next_action','locked')->assertJsonPath('data.recommended_next_route',null);
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertStatus(409);$this->assertSame($before,$this->state());
    }
    public function test_scene_deactivation_and_previous_posttest_denial_override_resume(): void
    {
        $this->start();$this->scene->update(['is_active'=>false]);$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertJsonPath('data.resumable',false);$this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertNotFound();$this->assertSame($before,$this->state());
        $prev=Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-previous','title'=>'Synthetic previous','is_active'=>true]);$this->scene->update(['is_active'=>true,'required_previous_scene_id'=>$prev->id]);$before=$this->state();
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertForbidden();$this->api('GET','vr/webxr/sessions/current')->assertJsonPath('data.resumable',false);$this->assertSame($before,$this->state());
    }
    public static function privilegedRoles(): array {return [['instructor',false],['admin',false],['super_admin',false],['student',true]];}
    #[DataProvider('privilegedRoles')]
    public function test_legitimate_bypass_does_not_override_module_deactivation(string $role,bool $bypass): void
    {
        $this->student->update(['role'=>$role,'can_bypass_prerequisites'=>$bypass]);$this->start(false);
        $this->api('GET','vr/webxr/sessions/current')->assertJsonPath('data.resumable',true);$this->module->update(['is_active'=>false]);$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertJsonPath('data.resumable',false);$this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertForbidden();$this->assertSame($before,$this->state());
    }
    public function test_persisted_eligibility_replaces_stale_user_module_and_scene_objects(): void
    {
        $s=$this->start();$service=app(LearningReadinessService::class);$this->assertTrue($service->vrEntryDecision($this->student,$this->scene)['allowed']);
        DB::table('users')->where('id',$this->student->id)->update(['status'=>'suspended']);$before=$this->state();$this->assertFalse($service->vrEntryDecision($this->student,$this->scene)['allowed']);$this->assertSame($before,$this->state());
    }
    public function test_unknown_role_and_ambiguous_sessions_do_not_grant(): void
    {
        $s=$this->start();$this->student->update(['role'=>'unknown-legacy-role']);$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertJsonPath('data.resumable',false);$this->assertSame($before,$this->state());
        $this->student->update(['role'=>'student']);$s->replicate()->save();$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertStatus(409);$this->assertSame($before,$this->state());
    }
    public function test_unleased_legacy_current_must_not_advertise_resume_for_disabled_module(): void
    {
        $this->start();$this->module->update(['is_active'=>false]);$before=$this->state();$this->api('GET','vr/sessions/current')->assertOk()->assertJsonPath('data.resumable',false);$this->assertSame($before,$this->state());
    }
    public function test_current_rechecks_module_changed_during_session_lookup(): void
    {
        $this->start();$armed=true;$afterChange=null;$moduleId=$this->module->id;
        VrSession::retrieved(function()use(&$armed,&$afterChange,$moduleId){
            if(!$armed)return;$armed=false;
            DB::table('training_modules')->where('id',$moduleId)->update(['is_active'=>false]);
            $afterChange=$this->state();
        });
        $this->api('GET','vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.resumable',false);
        $this->assertNotNull($afterChange);$this->assertSame($afterChange,$this->state());
        // Deterministic interleaving only: not a native concurrency/atomicity certificate.
    }
    public function test_role_revocation_and_final_transition_invalidate_stale_resume_objects(): void
    {
        $this->student->update(['role'=>'instructor']);$session=$this->start(false);
        $service=app(LearningReadinessService::class);$this->assertTrue($service->resumeAllowed($this->student,$session));
        DB::table('users')->where('id',$this->student->id)->update(['role'=>'student']);$before=$this->state();
        $this->assertFalse($service->resumeAllowed($this->student,$session));$this->assertSame($before,$this->state());
        DB::table('users')->where('id',$this->student->id)->update(['role'=>'instructor']);
        DB::table('vr_sessions')->where('id',$session->id)->update(['session_status'=>'interrupted']);$before=$this->state();
        $this->assertFalse($service->resumeAllowed($this->student,$session));$this->assertSame($before,$this->state());
    }
    public function test_expired_bearer_and_corrupt_or_final_session_do_not_grant_resume(): void
    {
        $s=$this->start();$rule=$s->completion_rule_snapshot;$s->update(['completion_rule_snapshot'=>array_merge($rule,['required_step_ids'=>[]])]);$before=$this->state();
        $this->api('GET','vr/webxr/sessions/current')->assertStatus(409);$this->assertSame($before,$this->state());
        $s->update(['completion_rule_snapshot'=>$rule,'completed_at'=>now()]);$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertStatus(409);$this->assertSame($before,$this->state());
        $this->travel(31)->days();$before=$this->state();$this->api('GET','vr/webxr/sessions/current')->assertUnauthorized();$this->assertSame($before,$this->state());
    }
    public function test_unleased_legacy_readiness_must_not_issue_launch_command(): void
    {
        $this->start();$this->module->update(['is_active'=>false]);$before=$this->state();$this->api('GET','vr/readiness/'.$this->module->id)->assertOk()->assertJsonPath('data.is_ready',false)->assertJsonPath('data.launch_command',null);$this->assertSame($before,$this->state());
    }
    public function test_unleased_device_status_must_not_recommend_denied_session(): void
    {
        $this->start();VrDevice::factory()->create(['user_id'=>$this->student->id,'status'=>'active','last_seen_at'=>now()]);$this->module->update(['is_active'=>false]);$before=$this->state();$r=$this->api('GET','vr/status')->assertOk();$this->assertNotEquals('/vr/sessions/'.$r->json('data.active_session_id'),$r->json('data.recommended_next_route'));$this->assertSame($before,$this->state());
    }
    public function test_unleased_material_cta_must_not_open_vr_for_disabled_module(): void
    {
        $this->start();EducationContent::create(['training_module_id'=>$this->module->id,'title'=>'Synthetic material','slug'=>'synthetic-r03','type'=>'module','is_active'=>true,'next_step_label'=>'Synthetic VR link','next_step_action'=>'open_vr']);$this->module->update(['is_active'=>false]);$before=$this->state();$r=$this->api('GET','education/modules/synthetic-r03')->assertOk();$this->assertNotSame('open_vr',$r->json('data.recommended_action.action'));$this->assertSame($before,$this->state());
    }
    public function test_missing_scene_or_legacy_unscoped_session_cannot_offer_launch(): void
    {
        $s=$this->start();$s->update(['scene_id'=>null]);$before=$this->state();
        $this->api('GET','modules/synthetic-r03/readiness')->assertOk()->assertJsonPath('data.next_action','locked')->assertJsonPath('data.can_launch_vr',false)->assertJsonPath('data.recommended_next_route',null);
        $this->assertSame($before,$this->state());
        $this->scene->update(['slug'=>'unresolvable-r03']);$before=$this->state();
        $this->api('GET','modules/synthetic-r03/readiness')->assertOk()->assertJsonPath('data.next_action','locked')->assertJsonPath('data.can_launch_vr',false)->assertJsonPath('data.recommended_next_route',null);
        $this->assertSame($before,$this->state());
    }
    public function test_all_four_affordances_preserve_positive_resume_and_non_vr_material(): void
    {
        $s=$this->start();VrDevice::factory()->create(['user_id'=>$this->student->id,'status'=>'active','last_seen_at'=>now()]);
        $content=EducationContent::create(['training_module_id'=>$this->module->id,'title'=>'Synthetic material','slug'=>'synthetic-r03','type'=>'module','is_active'=>true,'next_step_label'=>'Synthetic VR link','next_step_action'=>'open_vr']);$before=$this->state();
        $this->api('GET','vr/sessions/current')->assertOk()->assertJsonPath('data.resumable',true)->assertJsonPath('data.recommended_next_route','vr_session_status');
        $this->api('GET','vr/readiness/'.$this->module->id)->assertOk()->assertJsonPath('data.is_ready',true)->assertJsonPath('data.launch_command','LAUNCH_VR_'.$this->module->id);
        $this->api('GET','vr/status')->assertOk()->assertJsonPath('data.recommended_next_route','/vr/sessions/'.$s->id);
        $this->api('GET','education/modules/synthetic-r03')->assertOk()->assertJsonPath('data.recommended_action.action','open_vr');$this->assertSame($before,$this->state());
        $content->update(['next_step_action'=>'open_summary']);$this->module->update(['is_active'=>false]);$before=$this->state();
        $this->api('GET','education/modules/synthetic-r03')->assertOk()->assertJsonPath('data.recommended_action.action','open_summary');$this->assertSame($before,$this->state());
    }
    public function test_noncanonical_prerequisite_denial_cannot_leave_launch_recommendation(): void
    {
        $s=$this->start();$s->update(['session_status'=>'interrupted']);
        $previous=Scene::create(['training_module_id'=>$this->module->id,'slug'=>'synthetic-previous','title'=>'Synthetic previous','is_active'=>true]);
        $this->scene->update(['required_previous_scene_id'=>$previous->id]);$before=$this->state();
        $this->api('GET','modules/synthetic-r03/readiness')->assertOk()->assertJsonPath('data.can_launch_vr',false)->assertJsonPath('data.next_action','locked')->assertJsonPath('data.recommended_next_route',null);
        $this->api('POST','vr/webxr/sessions/start',['scene_slug'=>$this->scene->slug])->assertForbidden();$this->assertSame($before,$this->state());
    }
    public function test_content_list_detail_related_and_unbound_video_follow_central_authority(): void
    {
        $s=$this->start();$s->update(['session_status'=>'interrupted']);
        $content=EducationContent::create(['training_module_id'=>$this->module->id,'title'=>'Synthetic module','slug'=>'synthetic-r03','type'=>'module','category'=>'synthetic','is_active'=>true]);
        $video=EducationContent::create(['training_module_id'=>$this->module->id,'title'=>'Synthetic video','slug'=>'synthetic-video','type'=>'video','category'=>'synthetic','is_active'=>true]);
        $unbound=EducationContent::create(['title'=>'Synthetic unbound','slug'=>'synthetic-unbound','type'=>'video','category'=>'synthetic','is_active'=>true]);
        $before=$this->state();$r=$this->api('GET','education/modules/synthetic-r03')->assertOk()->assertJsonPath('data.recommended_action.action','open_vr');
        $related=collect($r->json('related_content'))->keyBy('id');$this->assertSame('open_simulation',$related[$video->id]['recommended_action']['action']);$this->assertSame('locked',$related[$unbound->id]['recommended_action']['action']);
        $items=collect($this->api('GET','education/modules')->assertOk()->json('data'))->keyBy('id');$this->assertSame('open_vr',$items[$content->id]['recommended_action']['action']);$this->assertSame('open_simulation',$items[$video->id]['recommended_action']['action']);$this->assertSame('locked',$items[$unbound->id]['recommended_action']['action']);$this->assertSame($before,$this->state());
        $this->module->update(['is_active'=>false]);$before=$this->state();
        $r=$this->api('GET','education/modules/synthetic-r03')->assertOk();$this->assertNotSame('open_vr',$r->json('data.recommended_action.action'));
        $related=collect($r->json('related_content'))->keyBy('id');$this->assertSame('locked',$related[$video->id]['recommended_action']['action']);
        $items=collect($this->api('GET','education/modules')->assertOk()->json('data'))->keyBy('id');$this->assertNotSame('open_vr',$items[$content->id]['recommended_action']['action']);$this->assertSame('locked',$items[$video->id]['recommended_action']['action']);$this->assertSame($before,$this->state());
    }
}
