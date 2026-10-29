<?php

namespace App\Services;

use App\Exceptions\VrIntegrityException;
use App\Models\Scene;
use App\Models\User;
use App\Models\VrDevice;
use App\Models\VrSession;
use Illuminate\Support\Facades\DB;

class VrSessionStartService
{
    public function __construct(private readonly LearningReadinessService $readiness, private readonly VrSessionIntegrityService $integrity) {}

    public function start(User $user, Scene $scene, ?VrDevice $device = null, ?int $replaceSessionId = null, array $deviceInfo = []): VrSession
    {
        return DB::transaction(function () use ($user, $scene, $device, $replaceSessionId, $deviceInfo) {
            // Parent user lock also serializes the empty-session case for START.
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($device) {
                $device = VrDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
                if ((int) $device->user_id !== (int) $user->id || $device->status !== 'active') {
                    throw new VrIntegrityException('Device does not belong to the active user.', [], 403);
                }
            }
            $scene = Scene::whereKey($scene->id)->firstOrFail();
            $decision = $this->readiness->vrEntryDecision($user, $scene);
            if (!$decision['allowed']) {
                throw new VrIntegrityException('VR entry prerequisites are not complete.', $decision, 403);
            }
            $active = VrSession::where('user_id', $user->id)->whereIn('session_status', ['starting', 'playing'])
                ->orderBy('id')->lockForUpdate()->get();
            if ($active->count() > 1) {
                throw new VrIntegrityException('Multiple active VR sessions require explicit reconciliation.', ['code' => 'vr_active_sessions_ambiguous'], 409);
            }
            $current = $active->first();
            $platform = $device ? 'quest' : 'webxr';
            if ($current && $current->scene_id === $scene->id && $current->device_id === $device?->id && $current->platform === $platform) {
                if ($current->completed_at || $current->completion_verified_at) {
                    throw new VrIntegrityException('Active session contains final facts.', ['code' => 'vr_session_state_conflict'], 409);
                }
                $this->integrity->ruleFor($current, $scene);
                return $current;
            }
            if ($current && ($current->completed_at || $current->completion_verified_at || $replaceSessionId !== $current->id)) {
                throw new VrIntegrityException('Explicit active-session transition is required.', ['code' => 'vr_active_session_conflict', 'active_session_id' => $current->id], 409);
            }
            $rule = $this->integrity->captureRule($scene);
            if ($rule['completion_rule_snapshot']['required_step_ids'] === []) {
                throw new VrIntegrityException('No required-step rule is configured.', ['code' => 'vr_required_steps_unconfigured']);
            }
            // Creation and interruption commit together, only after all validation.
            $session = VrSession::create($rule + [
                'user_id' => $user->id, 'device_id' => $device?->id,
                'training_module_id' => $scene->training_module_id, 'scene_id' => $scene->id,
                'pairing_id' => $device?->current_pairing_id, 'platform' => $platform,
                'session_status' => $device ? 'starting' : 'playing', 'progress_percentage' => 0,
                'started_at' => now(), 'last_activity_at' => now(),
                'summary_json' => ['device_info' => $deviceInfo, 'scene_slug' => $scene->slug, 'access_mode' => $decision['access_mode'], 'role' => $user->role],
            ]);
            if ($current) {
                $current->update(['session_status' => 'interrupted', 'interrupted_at' => now(),
                    'summary_json' => array_merge($current->summary_json ?? [], ['transition' => ['replacement_session_id' => $session->id, 'reason' => 'explicit_start_transition']])]);
            }
            return $session;
        });
    }
}
