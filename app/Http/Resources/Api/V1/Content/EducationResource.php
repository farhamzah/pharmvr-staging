<?php

namespace App\Http\Resources\Api\V1\Content;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use App\Services\AssetUrlService;

class EducationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $thumbnailUrl = $this->thumbnail_url;
        $typeNormalized = strtolower($this->type ?? '');
        
        // If it's a module type, prefer the parent TrainingModule's cover image
        if ($typeNormalized === 'module' && $this->trainingModule) {
            $thumbnailUrl = $this->trainingModule->cover_image_path ?? $thumbnailUrl;
        }

        // Resolve through AssetUrlService (handles all formats)
        $thumbnailUrl = AssetUrlService::resolve($thumbnailUrl);

        // Auto-generate YouTube thumbnail if missing
        if ($typeNormalized === 'video' && !$thumbnailUrl && $this->video_id && strtolower($this->platform ?? '') === 'youtube') {
            $thumbnailUrl = "https://i.ytimg.com/vi/{$this->video_id}/hqdefault.jpg";
        }

        // Emulator Bridge: Standardize localhost to 10.0.2.2 if accessed from emulator
        // but dynamic URL should handle this if request host is 10.0.2.2

        $learningPath = is_array($this->learning_path) ? $this->learning_path : [];
        $sceneSlug = $learningPath['scene_slug'] ?? null;
        $thumbnailType = $learningPath['thumbnail_type'] ?? $sceneSlug ?? $this->slug;
        $order = $learningPath['order'] ?? null;
        if (!$order && preg_match('/PH-CPOB-(\d+)/', (string) $this->code, $matches)) {
            $order = (int) $matches[1];
        }

        $data = [
            'id'                 => $this->id,
            'training_module_id' => $this->training_module_id,
            'title'              => $this->title,
            'slug'               => ($typeNormalized === 'module' && $this->trainingModule) ? $this->trainingModule->slug : $this->slug,
            'description'        => $this->description,
            'code'               => $this->code,
            'type'               => $this->type,
            'source_type'        => $this->source_type,
            'category'           => $this->category,
            'level'              => $this->level,
            'scene_slug'         => $sceneSlug,
            'order'              => $order,
            'status'             => $this->is_active ? 'available' : 'locked',
            'thumbnail_type'     => $thumbnailType,
            'route'              => $learningPath['route'] ?? null,
            'thumbnail_url'      => $thumbnailUrl,
            'image_url'          => $thumbnailUrl,
            'file_url'           => $this->file_url,
            'video_url'          => $this->video_url,
            'video_id'           => $this->video_id,
            'platform'           => $this->platform,
            'duration_minutes'   => $this->duration_minutes,
            'pages_count'        => $this->pages_count,
            'created_at'         => $this->created_at?->toIso8601String(),
            'updated_at'         => $this->updated_at?->toIso8601String(),
        ];

        // CTA & Recommendations
        $data['recommended_action'] = [
            'label'  => $this->next_step_label ?? 'Lanjut Belajar',
            'action' => $this->next_step_action ?? 'open_next',
        ];

        if ($typeNormalized === 'module') {
            $data['learning_path'] = $learningPath ?: [
                'has_pre_test'  => true,
                'has_vr_sim'    => true,
                'has_post_test' => true,
            ];
            $data['cta_label'] = 'Mulai Belajar';

            // Journey Progress from UserTrainingProgress
            $user = $request->user();
            if ($user && $this->training_module_id) {
                $progress = \App\Models\UserTrainingProgress::where('user_id', $user->id)
                    ->where('training_module_id', $this->training_module_id)
                    ->first();

                $data['journey'] = [
                    'pre_test' => [
                        'status' => $progress?->pre_test_status ?? 'available',
                        'label'  => 'Pre-Test',
                    ],
                    'vr_sim' => [
                        'status' => $progress?->vr_status ?? 'locked',
                        'label'  => 'VR Sim',
                    ],
                    'post_test' => [
                        'status' => $progress?->post_test_status ?? 'locked',
                        'label'  => 'Post-Test',
                    ],
                    'last_active_step' => $progress?->last_active_step ?? null,
                ];

                if (!$this->next_step_label) {
                    $nextAction = 'start_assessment';
                    $nextLabel  = 'Mulai Pre-Test';

                    $vrDecision = app(\App\Services\LearningReadinessService::class)->forModule($user, $this->trainingModule);
                    if ($vrDecision['can_launch_vr'] === true || $vrDecision['next_action'] === 'continue_vr') {
                        $nextAction = 'open_vr';
                        $nextLabel = $vrDecision['next_action'] === 'continue_vr' ? 'Lanjutkan Sesi VR' : 'Mulai Simulasi VR';
                    }

                    if (($progress?->vr_status ?? '') === 'completed') {
                        $nextAction = 'start_assessment'; // for post-test
                        $nextLabel  = 'Mulai Post-Test';
                    }

                    if (($progress?->post_test_status ?? '') === 'passed') {
                        $nextAction = 'open_summary';
                        $nextLabel  = 'Lihat Hasil';
                    }

                    $data['recommended_action'] = [
                        'label'  => $nextLabel,
                        'action' => $nextAction,
                    ];
                }
            }
        }

        if ($typeNormalized === 'video') {
            $data['cta_label'] = 'Tonton Video';
            if (strtolower($this->platform ?? '') === 'youtube' && $this->video_id) {
                $data['video_url'] = "https://www.youtube.com/watch?v={$this->video_id}";
            }
            if (!$this->next_step_label) {
                $data['recommended_action'] = [
                    'label'  => 'Coba Simulasi Terkait',
                    'action' => 'open_simulation',
                ];
            }
        }

        if ($typeNormalized === 'document') {
            $data['cta_label'] = 'Buka Dokumen';
            if (!$this->next_step_label) {
                $data['recommended_action'] = [
                    'label'  => 'Tanya PharmAI',
                    'action' => 'open_ai',
                ];
            }
        }

        // Stored progress and editorial CTA labels are not launch authority.
        if (in_array($data['recommended_action']['action'], ['open_vr', 'open_simulation', 'launch_vr', 'continue_vr'], true)) {
            $user = $request->user();
            $module = $this->trainingModule;
            $decision = $user && $module
                ? app(\App\Services\LearningReadinessService::class)->forModule($user, $module)
                : null;
            if (!$decision || !($decision['can_launch_vr'] === true || $decision['next_action'] === 'continue_vr')) {
                $data['recommended_action'] = ['label' => 'Scene terkunci', 'action' => 'locked'];
            }
        }

        return $data;
    }
}
