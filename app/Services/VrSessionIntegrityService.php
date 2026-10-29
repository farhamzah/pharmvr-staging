<?php

namespace App\Services;

use App\Exceptions\VrIntegrityException;
use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\UserTrainingProgress;
use App\Models\VrSession;
use Illuminate\Support\Facades\DB;

class VrSessionIntegrityService
{
    public const SCORE_PROVENANCE = 'unavailable_no_validated_server_scoring_rule';

    // Every evidence mutation and finish serializes on the same parent row.
    public function write(VrSession $session, int $userId, ?int $deviceId, callable $operation, bool $evidenceWrite = true): mixed
    {
        return DB::transaction(function () use ($session, $userId, $deviceId, $operation, $evidenceWrite) {
            [$locked, $scene] = $this->lockAuthorizedMutationContext(
                $session, $userId, $deviceId, $evidenceWrite ? 'evidence' : 'cleanup'
            );

            return $operation($locked, $scene);
        });
    }

    private function lockAuthorizedMutationContext(VrSession $session, int $userId, ?int $deviceId, string $mode): array
    {
        // Match START's parent order. Never acquire user/device after an unlocked session lock.
        $user = \App\Models\User::whereKey($userId)->lockForUpdate()->first();
        $device = $deviceId === null ? null : \App\Models\VrDevice::whereKey($deviceId)->lockForUpdate()->first();
        $locked = VrSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
        $this->authorize($locked, $userId, $deviceId);

        // A locking reread also detects changes made by an enclosing same-connection operation.
        $user = $user ? \App\Models\User::whereKey($userId)->lockForUpdate()->first() : null;
        if (!$user || !$user->isActive()
            || !in_array(strtolower((string) $user->role), ['student', 'user', 'admin', 'super_admin', 'superadmin', 'instructor', 'dosen', 'lecturer'], true)
            || ($deviceId !== null && (!$device || $device->status !== 'active'
                || (int) $device->user_id !== $userId || $locked->platform !== 'quest'))) {
            throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
        }
        if ($mode === 'finish' && $locked->session_status === 'completed'
            && $locked->completion_verified_at && $locked->completion_facts_json) {
            return [$locked, null]; // Immutable historical replay, not an evidence/Resume grant.
        }
        $this->assertWritable($locked);
        if ($mode === 'cleanup') {
            return [$locked, null]; // Existing interruption callbacks only change session cleanup fields.
        }

        $scene = $locked->scene_id ? Scene::whereKey($locked->scene_id)->lockForUpdate()->first() : null;
        if (!$scene || (int) $scene->training_module_id !== (int) $locked->training_module_id) {
            throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
        }
        $previous = $scene->required_previous_scene_id
            ? Scene::whereKey($scene->required_previous_scene_id)->lockForUpdate()->first() : null;
        if ($scene->required_previous_scene_id && !$previous) {
            throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
        }
        $config = app(ProductionPathService::class)->scene($scene->canonicalSlug());
        $requiredSlugs = array_unique(array_filter([$previous?->slug, $config['previous_slug'] ?? null]));
        $slugs = array_unique(array_merge([$scene->canonicalSlug()], $requiredSlugs));
        $modules = TrainingModule::where('id', $locked->training_module_id)->orWhereIn('slug', $slugs)
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($requiredSlugs as $slug) {
            if ($modules->where('slug', $slug)->count() !== 1) {
                throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
            }
        }
        $assessments = \App\Models\Assessment::whereIn('module_id', $modules->pluck('id'))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($assessments->groupBy(fn ($assessment) => $assessment->module_id.':'.$assessment->type->value) as $group) {
            if ($group->filter(fn ($assessment) => $assessment->status->value === 'active')->count() > 1
                || ($group->first()->type->value === 'posttest'
                    && $modules->whereIn('slug', $requiredSlugs)->contains('id', $group->first()->module_id) && $group->count() > 1)) {
                throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
            }
        }
        $assessmentIds = $assessments->pluck('id');
        \App\Models\AssessmentAttempt::where('user_id', $userId)->whereIn('assessment_id', $assessmentIds)
            ->orderBy('id')->lockForUpdate()->get();

        // No consistent read precedes the authority locks above: a lock wait must not pin a stale snapshot.
        // Existing snapshot/integrity errors retain their 409 contract before new eligibility denial.
        $this->ruleFor($locked, $scene);
        if (app(LearningReadinessService::class)->vrEntryDecision($user, $scene)['allowed'] !== true) {
            throw new VrIntegrityException('Session mutation is not authorized.', [], 403);
        }
        return [$locked, $scene];
    }

    private function authorize(VrSession $session, int $userId, ?int $deviceId): void
    {
        if ((int) $session->user_id !== $userId
            || ($deviceId !== null && (int) $session->device_id !== $deviceId)
            || ($deviceId === null && ($session->device_id !== null || $session->platform !== 'webxr'))) {
            throw new VrIntegrityException('Session ownership/device mismatch.', [], 403);
        }
    }

    private function assertWritable(VrSession $session): void
    {
        if (!in_array($session->session_status, ['starting', 'playing'], true)
            || $session->completed_at !== null || $session->completion_verified_at !== null) {
            throw new VrIntegrityException('Session is not writable.', ['code' => 'vr_session_not_active']);
        }
    }

    public function resolveScene(int $moduleId, ?string $slug = null): Scene
    {
        $query = Scene::where('training_module_id', $moduleId)->active();
        if ($slug !== null) {
            $query->where('slug', $slug);
        }
        $scenes = $query->limit(2)->get();
        if ($scenes->count() !== 1) {
            throw new VrIntegrityException('An unambiguous scene in this module is required.', ['code' => 'vr_scene_configuration']);
        }

        return $scenes->first();
    }

    public function sceneFor(VrSession $session): Scene
    {
        $scene = $session->scene_id ? Scene::find($session->scene_id) : null;
        if (!$scene || (int) $scene->training_module_id !== (int) $session->training_module_id) {
            throw new VrIntegrityException('Scene/module mismatch.', ['code' => 'vr_scene_configuration']);
        }
        return $scene;
    }

    public function captureRule(Scene $scene): array
    {
        $steps = $scene->steps()->orderBy('id')->get()->map(fn ($step) => [
            'id' => (int) $step->id, 'slug' => $step->slug, 'is_required' => (bool) $step->is_required,
        ]);
        $required = $steps->where('is_required', true);
        $snapshot = [
            'version' => 'PHVR-002A/v1', 'scene_id' => (int) $scene->id,
            'training_module_id' => (int) $scene->training_module_id, 'captured_at' => now()->toIso8601String(),
            'steps' => $steps->values()->all(), 'required_step_ids' => $required->pluck('id')->values()->all(),
            'required_step_slugs' => $required->pluck('slug')->values()->all(),
        ];
        return ['completion_rule_snapshot' => $snapshot, 'completion_rule_hash' => $this->ruleHash($snapshot),
            'completion_rule_captured_at' => now()];
    }

    private function ruleHash(array $rule): string
    {
        // MySQL JSON may reorder object keys; list order is meaningful and retained.
        $canonicalize = function (array $value) use (&$canonicalize): array {
            if (!array_is_list($value)) { ksort($value); }
            foreach ($value as &$item) { if (is_array($item)) { $item = $canonicalize($item); } }
            return $value;
        };
        return hash('sha256', json_encode($canonicalize($rule)));
    }

    public function ruleFor(VrSession $session, Scene $scene): array
    {
        $rule = $session->completion_rule_snapshot;
        if (!$rule) {
            throw new VrIntegrityException('Legacy session has no captured completion rule; interrupt explicitly and start fresh.', ['code' => 'vr_rule_snapshot_missing'], 409);
        }
        if (($rule['version'] ?? null) !== 'PHVR-002A/v1' || ($rule['scene_id'] ?? null) !== $scene->id
            || ($rule['training_module_id'] ?? null) !== $session->training_module_id
            || !$session->completion_rule_captured_at
            || !hash_equals((string) $session->completion_rule_hash, $this->ruleHash($rule))) {
            throw new VrIntegrityException('Captured session rule is inconsistent.', ['code' => 'vr_rule_snapshot_invalid'], 409);
        }
        return $rule;
    }

    public function acceptedEvidence(VrSession $session, Scene $scene): \Illuminate\Support\Collection
    {
        // One definition for current/resume, progress and final verification.
        $steps = $session->completion_rule_snapshot
            ? collect($this->ruleFor($session, $scene)['steps'])
            : $scene->steps()->get()->map(fn ($step) => ['id' => $step->id, 'slug' => $step->slug]);
        $liveIds = $scene->steps()->pluck('id');
        $ids = $session->stepCompletions()->whereNotNull('completed_at')
            ->whereIn('scene_step_id', $liveIds)->distinct()->pluck('scene_step_id');
        return $steps->whereIn('id', $ids)->unique('id')->values();
    }

    public function assertStep(Scene $scene, mixed $slug): void
    {
        if ($slug !== null && (!is_string($slug) || !$scene->steps()->where('slug', $slug)->exists())) {
            throw new VrIntegrityException('Step does not belong to the session scene.', ['code' => 'vr_foreign_step']);
        }
    }

    public function evidenceFacts(VrSession $session, Scene $scene): array
    {
        $rule = $this->ruleFor($session, $scene);
        $accepted = $this->acceptedEvidence($session, $scene);
        $ids = $accepted->pluck('id');
        $required = collect($rule['steps'])->where('is_required', true);
        $missing = $required->whereNotIn('id', $ids);

        return [
            'required_count' => $required->count(),
            'completed_required_count' => $required->count() - $missing->count(),
            'missing_required_steps' => $missing->pluck('slug')->values()->all(),
            'required_step_ids' => $required->pluck('id')->values()->all(),
            'completed_step_ids' => $accepted->pluck('id')->all(),
            'completed_steps' => $accepted->pluck('slug')->all(),
            'rule_snapshot_version' => $rule['version'], 'rule_snapshot_hash' => $session->completion_rule_hash,
        ];
    }

    public function step(VrSession $session, int $userId, ?int $deviceId, array $input): array
    {
        return $this->write($session, $userId, $deviceId, function ($locked, $scene) use ($input) {
            $ruleStep = collect($this->ruleFor($locked, $scene)['steps'])->firstWhere('slug', $input['step_slug']);
            $step = $ruleStep ? $scene->steps()->whereKey($ruleStep['id'])->first() : null;
            if (!$step) {
                throw new VrIntegrityException('Step is not a member of this session rule and scene.', ['code' => 'vr_foreign_step']);
            }
            $slug = $ruleStep['slug'];
            $completion = $locked->stepCompletions()->where('scene_step_id', $step->id)->whereNotNull('completed_at')->orderBy('id')->first();
            $isNewCompletion = $completion === null;
            if (!$completion) {
                $completion = $locked->stepCompletions()->create([
                    'scene_step_id' => $step->id,
                    // Compatibility column, explicitly telemetry, never summed as official score.
                    'score' => $input['score'] ?? 0,
                    'time_seconds' => $input['time_seconds'] ?? 0,
                    'mistakes_count' => $input['mistakes_count'] ?? 0,
                    'completed_at' => now(),
                    'metadata' => ['client_telemetry' => $input, 'score_provenance' => 'client_telemetry'],
                ]);
                $locked->events()->create([
                    'user_id' => $locked->user_id, 'device_id' => $locked->device_id,
                    'training_module_id' => $locked->training_module_id,
                    'event_type' => 'step_completed', 'event_category' => 'step_complete',
                    'event_timestamp' => now(),
                    'event_payload' => ['step_slug' => $slug, 'completion_id' => $completion->id],
                ]);
            }
            $facts = $this->evidenceFacts($locked, $scene);
            $progress = $facts['required_count'] > 0
                ? (int) floor(100 * $facts['completed_required_count'] / $facts['required_count']) : 0;
            if ($isNewCompletion) {
                $locked->update(['progress_percentage' => $progress, 'current_step' => $slug, 'last_activity_at' => now()]);
            }

            return $facts + [
                'completion_id' => $completion->id, 'step_slug' => $slug,
                'score' => null, 'running_total' => null, 'score_provenance' => self::SCORE_PROVENANCE,
                'client_score' => (float) $completion->score,
                'progress_percentage' => $progress,
                'steps_remaining' => count($facts['missing_required_steps']),
            ];
        });
    }

    public function finish(VrSession $session, int $userId, ?int $deviceId, array $telemetry): array
    {
        return DB::transaction(function () use ($session, $userId, $deviceId, $telemetry) {
            [$locked, $scene] = $this->lockAuthorizedMutationContext($session, $userId, $deviceId, 'finish');
            if ($locked->session_status === 'completed' && $locked->completion_verified_at && $locked->completion_facts_json) {
                return $locked->completion_facts_json;
            }
            $this->assertWritable($locked);
            $facts = $this->evidenceFacts($locked, $scene);
            if ($facts['required_count'] === 0) {
                throw new VrIntegrityException('No required-step completion rule is configured.', $facts + ['code' => 'vr_required_steps_unconfigured']);
            }
            if ($facts['missing_required_steps'] !== []) {
                throw new VrIntegrityException('Required VR steps are incomplete.', $facts + ['code' => 'vr_required_steps_incomplete']);
            }
            $now = now();
            $result = $facts + [
                'session_id' => $locked->id, 'status' => 'completed', 'session_status' => 'completed',
                'completion_verified' => true, 'verification_version' => 'PHVR-002',
                'verified_at' => $now->toIso8601String(),
                'total_score' => null, 'rank' => null, 'score_provenance' => self::SCORE_PROVENANCE,
                'duration_seconds' => $locked->started_at ? max(0, (int) $locked->started_at->diffInSeconds($now)) : null,
                'total_mistakes' => $locked->events()->where('event_category', 'mistake')->count(),
            ];
            $locked->update([
                'session_status' => 'completed', 'progress_percentage' => 100,
                'completed_at' => $now, 'last_activity_at' => $now, 'completion_verified_at' => $now,
                'total_score' => null, 'score_provenance' => self::SCORE_PROVENANCE,
                'duration_seconds' => $result['duration_seconds'], 'total_mistakes' => $result['total_mistakes'],
                'summary_json' => array_merge($locked->summary_json ?? [], ['client_completion_telemetry' => $telemetry]),
                'completion_facts_json' => $result,
            ]);
            $this->syncJourney($locked, $scene);
            $nextScene = Scene::where('training_module_id', $locked->training_module_id)
                ->where('order_index', '>', $scene->order_index)->active()->ordered()->first();
            $result['next_scene'] = $nextScene ? [
                'slug' => $nextScene->slug, 'title' => $nextScene->title,
                'is_locked' => !$nextScene->isUnlockedFor($locked->user),
            ] : null;
            $locked->update(['completion_facts_json' => $result]);

            // Existing heuristic analytics/AI must not manufacture a score for this result.
            // They remain unchanged for historical data; no unverified score-based award is issued.
            return $result;
        });
    }

    protected function syncJourney(VrSession $session, Scene $scene): void
    {
        $sceneModuleId = TrainingModule::where('slug', $scene->canonicalSlug())->value('id');
        $moduleIds = array_unique(array_filter([$session->training_module_id, $sceneModuleId]));
        sort($moduleIds);
        foreach ($moduleIds as $moduleId) {
            $progress = UserTrainingProgress::firstOrCreate(
                ['user_id' => $session->user_id, 'training_module_id' => $moduleId],
                ['pre_test_status' => 'available', 'vr_status' => 'locked', 'post_test_status' => 'locked']
            );
            $progress = UserTrainingProgress::whereKey($progress->id)->lockForUpdate()->firstOrFail();
            $progress->update([
                'vr_status' => 'completed',
                'post_test_status' => $progress->post_test_status === 'locked' ? 'available' : $progress->post_test_status,
                'last_active_step' => 'post_test', 'last_accessed_at' => now(),
            ]);
        }
    }
}
