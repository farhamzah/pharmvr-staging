<?php

namespace App\Http\Controllers\Api\V1\Vr;

use App\Http\Controllers\Controller;
use App\Models\VrSession;
use App\Models\User;
use App\Exceptions\VrIntegrityException;
use Illuminate\Auth\AuthenticationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Services\Ai\VrAiGuideService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class VrAiController extends Controller
{
    use ApiResponse;

    protected $vrAiService;

    public function __construct(VrAiGuideService $vrAiService)
    {
        $this->vrAiService = $vrAiService;
    }

    /**
     * Generate context-aware hint for VR headset.
     * 
     * Endpoint: POST /api/v1/vr/ai/hint
     */
    public function generateHint(Request $request)
    {
        $request->validate([
            'session_id' => 'required|integer',
            'module_slug' => 'nullable|string',
            'current_step' => 'nullable|string',
            'progress_percentage' => 'nullable|numeric',
            'recent_events' => 'required|array',
        ]);

        $session = $this->authorizedSession($request);
        

        $context = $request->only(['module_slug', 'current_step', 'progress_percentage']);
        $interaction = $this->vrAiService->generateHint($session, $request->recent_events, $context, $request->user());

        return $this->successResponse($this->formatVrAiResponse($interaction), 'AI hint generated.');
    }

    /**
     * Generate a passive reminder.
     * 
     * Endpoint: POST /api/v1/vr/ai/reminder
     */
    public function generateReminder(Request $request)
    {
        $request->validate([
            'session_id' => 'required|integer',
            'module_slug' => 'nullable|string',
            'current_step' => 'nullable|string',
            'progress_percentage' => 'nullable|numeric',
            'topic' => 'required|string',
        ]);

        $session = $this->authorizedSession($request);
        
        $context = $request->only(['module_slug', 'current_step', 'progress_percentage']);
        $interaction = $this->vrAiService->generateReminder($session, $request->topic, $context, $request->user());

        return $this->successResponse($this->formatVrAiResponse($interaction), 'AI reminder generated.');
    }

    /**
     * Generate event feedback.
     * 
     * Endpoint: POST /api/v1/vr/ai/feedback
     */
    public function generateFeedback(Request $request)
    {
        $request->validate([
            'session_id' => 'required|integer',
            'module_slug' => 'nullable|string',
            'current_step' => 'nullable|string',
            'progress_percentage' => 'nullable|numeric',
            'event_type' => 'required|string',
            'event' => 'required|array',
            'user_action_summary' => 'nullable|string',
        ]);

        $session = $this->authorizedSession($request);
        
        $context = $request->only(['module_slug', 'current_step', 'progress_percentage', 'user_action_summary', 'event_type']);
        $interaction = $this->vrAiService->generateFeedback($session, $request->event, $context, $request->user());

        return $this->successResponse($this->formatVrAiResponse($interaction), 'AI feedback generated.');
    }

    private function authorizedSession(Request $request): VrSession
    {
        $principal = $request->user();
        if (!$principal instanceof User || !$request->bearerToken()
            || !$principal->currentAccessToken() instanceof PersonalAccessToken) {
            throw new AuthenticationException();
        }
        try {
            $user = User::find($principal->id);
            $session = VrSession::find($request->integer('session_id'));
        } catch (\Throwable) {
            throw new HttpException(500, 'AI assistance could not be authorized.');
        }
        if (!$user || !$user->isActive() || !in_array(strtolower((string) $user->role), ['student', 'user'], true)
            || $user->can_bypass_prerequisites || !$session || (int) $session->user_id !== (int) $user->id
            || $session->device_id !== null || $session->platform !== 'webxr'
            || !in_array($session->session_status, ['starting', 'playing'], true)
            || $session->completed_at !== null || $session->completion_verified_at !== null) {
            throw new VrIntegrityException('AI assistance is not authorized.', [], 403);
        }
        // The service evaluates the frozen central authority under locks before calling the provider.
        return $session;
    }

    /**
     * Standardize response for VR Consumption.
     */
    private function formatVrAiResponse(\App\Models\VrAiInteraction $interaction): array
    {
        return [
            'interaction_id' => $interaction->id,
            'mode' => $interaction->hint_type,
            'short_text' => $interaction->output_text,
            'display_text' => $interaction->display_text,
            'speech_text' => $interaction->speech_text,
            'severity' => $interaction->severity,
            'recommended_next_action' => $interaction->recommended_next_action,
            'metadata' => $interaction->metadata,
        ];
    }
}
