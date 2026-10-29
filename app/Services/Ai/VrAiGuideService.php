<?php

namespace App\Services\Ai;

use App\Models\VrSession;
use App\Models\User;
use App\Exceptions\VrIntegrityException;
use App\Services\VrSessionIntegrityService;
use App\Services\Ai\Dto\AiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Models\VrAiInteraction;
use App\Models\AiUsageLog;
use App\Services\Ai\Providers\AiProviderInterface;

class VrAiGuideService
{
    protected AiProviderInterface $provider;
    protected AiPromptBuilder $promptBuilder;
    protected \App\Services\VrRuleService $ruleService;

    public function __construct(
        AiProviderInterface $provider, 
        AiPromptBuilder $promptBuilder,
        \App\Services\VrRuleService $ruleService
    ) {
        $this->provider = $provider;
        $this->promptBuilder = $promptBuilder;
        $this->ruleService = $ruleService;
    }

    /**
     * Generate a contextual hint in VR.
     */
    public function generateHint(VrSession $session, array $recentEvents, array $context = [], ?User $principal = null): VrAiInteraction
    {
        $contextString = $this->promptBuilder->buildVrContext($recentEvents, $context);
        
        $messages = [
            ['role' => 'system', 'content' => $this->promptBuilder->getSystemPrompt('vr_hint')],
            ['role' => 'user', 'content' => "Context: $contextString. Give a hint."]
        ];

        $aiResponse = $this->generateAuthorizedResponse($session, $principal, $messages);

        return $this->authorizedBoundary($session, $principal, function (VrSession $session) use ($aiResponse, $recentEvents, $context) {
            $interaction = VrAiInteraction::create([
                'user_id' => $session->user_id,
                'vr_session_id' => $session->id,
                'training_module_id' => $session->training_module_id,
                'trigger_event_type' => $recentEvents[0]['event_type'] ?? 'unknown',
                'hint_type' => 'hint',
                'input_context' => array_merge($recentEvents, ['meta' => $context]),
                'output_text' => $aiResponse->content,
                'display_text' => $aiResponse->content,
                'speech_text' => $aiResponse->content,
                'severity' => 'info',
                'recommended_next_action' => 'Proceed with caution',
                'is_voice_suitable' => true,
                'metadata' => $aiResponse->metadata
            ]);

            $this->logUsage($session->user_id, 'vr_hint', $interaction, [
                'vr_session_id' => $session->id,
                'ai_response' => $aiResponse,
                'domain_mode' => 'cleanroom_supervisor'
            ]);

            return $interaction;
        });
    }

    /**
     * Generate a passive reminder.
     */
    public function generateReminder(VrSession $session, string $topic, array $context = [], ?User $principal = null): VrAiInteraction
    {
        $contextString = $this->promptBuilder->buildVrContext([], $context);
        
        $messages = [
            ['role' => 'system', 'content' => $this->promptBuilder->getSystemPrompt('vr_reminder')],
            ['role' => 'user', 'content' => "Topic: $topic. Context: $contextString"]
        ];

        $aiResponse = $this->generateAuthorizedResponse($session, $principal, $messages);

        return $this->authorizedBoundary($session, $principal, function (VrSession $session) use ($aiResponse, $topic, $context) {
            $interaction = VrAiInteraction::create([
                'user_id' => $session->user_id,
                'vr_session_id' => $session->id,
                'training_module_id' => $session->training_module_id,
                'trigger_event_type' => 'timer_reminder',
                'hint_type' => 'reminder',
                'input_context' => ['topic' => $topic, 'meta' => $context],
                'output_text' => $aiResponse->content,
                'display_text' => $aiResponse->content,
                'speech_text' => $aiResponse->content,
                'severity' => 'info',
                'is_voice_suitable' => true,
                'metadata' => $aiResponse->metadata
            ]);

            $this->logUsage($session->user_id, 'vr_reminder', $interaction, [
                'vr_session_id' => $session->id,
                'ai_response' => $aiResponse,
                'domain_mode' => 'hygiene_reminder'
            ]);

            return $interaction;
        });
    }

    /**
     * Generate event feedback.
     */
    public function generateFeedback(VrSession $session, array $event, array $context = [], ?User $principal = null): VrAiInteraction
    {
        // 1. Logic Layer: Deterministic Evaluation
        $eventType = $context['event_type'] ?? ($event['event_type'] ?? 'user_action');
        $ruleResult = $this->ruleService->evaluate($eventType, $event);

        // 2. Narrative Layer: AI Explanation based on Facts
        $augmentedContext = array_merge($context, [
            'rule_id' => $ruleResult['rule_id'],
            'factual_description' => $ruleResult['factual_description'],
            'is_correct' => $ruleResult['is_correct']
        ]);

        $contextString = $this->promptBuilder->buildVrContext([$event], $augmentedContext);
        
        $messages = [
            ['role' => 'system', 'content' => $this->promptBuilder->getSystemPrompt('vr_feedback')],
            ['role' => 'user', 'content' => "Action Evaluate: $contextString."]
        ];

        $aiResponse = $this->generateAuthorizedResponse($session, $principal, $messages);

        // 3. Persist Final Result
        return $this->authorizedBoundary($session, $principal, function (VrSession $session) use ($aiResponse, $eventType, $event, $augmentedContext, $ruleResult) {
            $interaction = VrAiInteraction::create([
                'user_id' => $session->user_id,
                'vr_session_id' => $session->id,
                'training_module_id' => $session->training_module_id,
                'trigger_event_type' => $eventType,
                'hint_type' => 'feedback',
                'input_context' => array_merge($event, ['meta' => $augmentedContext]),
                'output_text' => $aiResponse->content,
                'display_text' => $aiResponse->content,
                'speech_text' => $aiResponse->content,
                'severity' => $ruleResult['severity'], // Logic-driven severity
                'is_voice_suitable' => true,
                'metadata' => array_merge($aiResponse->metadata, ['rule_result' => $ruleResult])
            ]);

            $this->logUsage($session->user_id, 'vr_feedback', $interaction, [
                'vr_session_id' => $session->id,
                'ai_response' => $aiResponse,
                'domain_mode' => 'session_evaluator'
            ]);

            return $interaction;
        });
    }

    private function generateAuthorizedResponse(VrSession $session, ?User $principal, array $messages): AiResponse
    {
        // An enclosing transaction could retain authority locks across provider latency: refuse it.
        if (DB::transactionLevel() !== 0) {
            throw new HttpException(503, 'AI assistance is temporarily unavailable.');
        }
        $this->authorizedBoundary($session, $principal, fn (VrSession $locked) => $locked);
        try {
            return $this->provider->generateResponse($messages, ['is_vr' => true]);
        } catch (\Throwable) {
            // No provider payload/exception chain is exposed or attached to application logging.
            throw new HttpException(503, 'AI assistance is temporarily unavailable.');
        }
    }

    private function authorizedBoundary(VrSession $session, ?User $principal, callable $operation): mixed
    {
        if (!$principal || !$principal->currentAccessToken() instanceof PersonalAccessToken) {
            throw new AuthenticationException();
        }
        $credential = $principal->currentAccessToken();
        try {
            // Reuse G1 verbatim: user -> session -> scene/module/prerequisite/snapshot authority.
            // A null device is the existing bearer/WebXR binding, never a device-credential fallback.
            return app(VrSessionIntegrityService::class)->write($session, (int) $principal->id, null,
                function (VrSession $locked) use ($principal, $credential, $operation) {
                    $user = User::whereKey($principal->id)->lockForUpdate()->first();
                    if (!$user || !$user->isActive() || !in_array(strtolower((string) $user->role), ['student', 'user'], true)
                        || $user->can_bypass_prerequisites) {
                        throw new VrIntegrityException('AI assistance is not authorized.', [], 403);
                    }
                    // Check the original bearer again after latency; revoked/replaced/expired is not authority.
                    $token = PersonalAccessToken::whereKey($credential->id)->lockForUpdate()->first();
                    $minutes = config('sanctum.expiration');
                    if (!$token || (int) $token->tokenable_id !== (int) $user->id
                        || $token->tokenable_type !== $user->getMorphClass()
                        || !hash_equals((string) $credential->token, (string) $token->token)
                        || ($token->expires_at && $token->expires_at->isPast())
                        || ($minutes && $token->created_at->lte(now()->subMinutes($minutes)))) {
                        throw new AuthenticationException();
                    }
                    return $operation($locked);
                });
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (VrIntegrityException | ModelNotFoundException) {
            throw new VrIntegrityException('AI assistance is not authorized.', [], 403);
        } catch (\Throwable) {
            // G1 transaction already rolled back both writes. Do not attach raw SQL/bindings as previous.
            throw new HttpException(500, 'AI assistance could not be stored.');
        }
    }

    /**
     * Internal telemetry logging.
     */
    private function logUsage(int $userId, string $type, $source, array $params)
    {
        $aiResponse = $params['ai_response'] ?? null;
        $meta = $aiResponse ? $aiResponse->metadata : [];

        AiUsageLog::create([
            'user_id' => $userId,
            'interaction_type' => $type,
            'source_type' => $source ? get_class($source) : 'stateless',
            'source_id' => $source ? $source->id : 0,
            'provider_name' => $meta['provider'] ?? 'unknown',
            'model_name' => $meta['model'] ?? 'unknown',
            'latency_ms' => $meta['latency'] ?? null,
            'prompt_tokens' => $meta['tokens']['prompt'] ?? null,
            'completion_tokens' => $meta['tokens']['completion'] ?? null,
            'total_tokens' => $meta['tokens']['total'] ?? null,
            'domain_mode' => $params['domain_mode'] ?? null,
            'vr_session_id' => $params['vr_session_id'] ?? null,
            'metadata' => array_merge($params['metadata'] ?? [], [
                'is_voice' => true
            ])
        ]);
    }
}
