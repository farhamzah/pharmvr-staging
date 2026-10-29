<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\EnsureActiveApiAccount;

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Content\HomeController;
use App\Http\Controllers\Api\V1\Content\EducationController;
use App\Http\Controllers\Api\V1\Content\NewsController;
use App\Http\Controllers\Api\V1\Ai\PharmaiChatController;
use App\Http\Controllers\Api\V1\Ai\AiChatController;
use App\Http\Controllers\Api\V1\Ai\AiAvatarGuideController;
use App\Http\Controllers\Admin\Ai\AiKnowledgeSourceController;
use App\Http\Controllers\Admin\Ai\AiAvatarProfileController;
use App\Http\Controllers\Admin\Ai\AiAvatarScenePromptController;
use App\Http\Controllers\Admin\Api\AdminDashboardSummaryController;
use App\Http\Controllers\Admin\Api\AdminAssessmentController;
use App\Http\Controllers\Admin\Api\AdminAttemptController;
use App\Http\Controllers\Admin\Api\AdminAuditLogController;
use App\Http\Controllers\Admin\Api\AdminCohortController;
use App\Http\Controllers\Admin\Api\AdminCompletionCertificateController;
use App\Http\Controllers\Admin\Api\AdminModuleController;
use App\Http\Controllers\Admin\Api\AdminQuestionController;
use App\Http\Controllers\Admin\Api\AdminReportController;
use App\Http\Controllers\Admin\Api\AdminSceneController;
use App\Http\Controllers\Admin\Api\AdminUserController;
use App\Http\Controllers\Admin\Api\AdminVrSceneContentController;
use App\Http\Controllers\Admin\Api\AdminVrSceneLayoutController;
use App\Http\Controllers\Api\V1\Vr\VrSceneContentController;
use App\Http\Controllers\Api\V1\Vr\VrSceneLayoutController;
use App\Http\Controllers\Api\V1\Vr\VrAiController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\Analytics\AnalyticsController;
use App\Http\Controllers\Api\V1\App\AppSettingController;

Route::prefix('v1')->group(function () {
    // Media Proxy (Public)
    Route::get('/media/{path}', [MediaController::class, 'serve'])->where('path', '.*');

    // Public Auth Routes
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/google', [AuthController::class, 'googleLogin']);
    Route::post('/auth/webxr/exchange', [\App\Http\Controllers\Api\V1\Auth\WebxrHandoffController::class, 'exchange'])
        ->middleware('throttle:20,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
    // Public App Routes (Settings, etc)
    Route::get('/app/settings', [AppSettingController::class, 'index']);

    // Public Certificate Verification (no auth required)
    Route::get('/public/certificates/{certificateId}/verify', [\App\Http\Controllers\Api\V1\Vr\CertificateVerificationController::class, 'verify'])
        ->middleware('throttle:60,1');

    // Protected Routes
    Route::middleware(['auth:sanctum', EnsureActiveApiAccount::class])->group(function () {
        // Auth
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout'])
            ->withoutMiddleware(EnsureActiveApiAccount::class);
        Route::post('/auth/webxr/handoff', [\App\Http\Controllers\Api\V1\Auth\WebxrHandoffController::class, 'create'])
            ->middleware('throttle:20,1');
        
        // Profile
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::post('/profile', [ProfileController::class, 'update']);
        Route::put('/profile/password', [ProfileController::class, 'changePassword']);

        // Home Hub
        Route::get('/home', [HomeController::class, 'index']);
        Route::get('/modules/{moduleSlug}/readiness', [\App\Http\Controllers\Api\V1\Vr\VrStatusController::class, 'moduleReadiness']);

        // Edukasi
        Route::get('/edukasi', [EducationController::class, 'index']);
        Route::get('/edukasi/{slug}', [EducationController::class, 'show']);
        Route::get('/education/modules', [EducationController::class, 'index']);
        Route::get('/education/modules/{slug}', [EducationController::class, 'show']);

        // News
        Route::get('/news', [NewsController::class, 'index']);
        Route::get('/news/sources', [NewsController::class, 'sources']);
        Route::get('/news/categories', [NewsController::class, 'categories']);
        Route::get('/news/{slug}', [NewsController::class, 'show']);

        // Assessments
        Route::get('/assessments/{moduleSlug}/{type}', [\App\Http\Controllers\Api\V1\Assessment\AssessmentController::class, 'intro']);
        Route::post('/assessments/{assessment}/start', [\App\Http\Controllers\Api\V1\Assessment\AssessmentController::class, 'start']);
        
        // New Question Bank Based Assessments
        Route::get('/modules/{module:slug}/assessments/{type}/start', [\App\Http\Controllers\Api\AssessmentDeliveryController::class, 'start']);

        // Assessment Attempts
        Route::get('/assessment-attempts/{attempt}', [\App\Http\Controllers\Api\V1\Assessment\AssessmentController::class, 'questions']);
        Route::post('/assessment-attempts/{attempt}/submit', [\App\Http\Controllers\Api\V1\Assessment\AssessmentController::class, 'submit'])
            ->middleware('throttle:20,1');
        Route::get('/assessment-attempts/{attempt}/result', [\App\Http\Controllers\Api\V1\Assessment\AssessmentController::class, 'results']);

        // Phase 4: VR Backend (Mobile Side - Auth Required)
        Route::prefix('vr')->group(function () {
            // Pairing
            Route::prefix('pairings')->group(function () {
                Route::post('/start', [\App\Http\Controllers\Api\V1\Vr\VrPairingController::class, 'start']);
                Route::get('/current', [\App\Http\Controllers\Api\V1\Vr\VrPairingController::class, 'current']);
                Route::post('/{pairing}/cancel', [\App\Http\Controllers\Api\V1\Vr\VrPairingController::class, 'cancel']);
            });
            
            // Session Initiation (Mobile/Legacy)
            Route::prefix('sessions')->group(function () {
                Route::get('/current', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'current']);
                Route::post('/start', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'mobileStart']);
                Route::get('/{session}', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'show']);
            });

            // Scene Registry (WebXR + Flutter) - moved to public

            // Production Path Report & Certificate
            Route::get('/reports/production-path', [\App\Http\Controllers\Api\V1\Vr\ProductionPathReportController::class, 'show']);
            Route::post('/certificates/production-path/generate', [\App\Http\Controllers\Api\V1\Vr\ProductionPathReportController::class, 'generateCertificate']);
            Route::get('/certificates/production-path/download', [\App\Http\Controllers\Api\V1\Vr\ProductionPathReportController::class, 'download']);

            // WebXR Session Lifecycle (Browser-based VR)
            Route::prefix('webxr/sessions')->group(function () {
                Route::post('/start', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'start']);
                Route::get('/current', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'current']);
                Route::get('/{session}', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'show']);
                Route::post('/{session}/events', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'storeEvent'])
                    ->middleware('throttle:120,1');
                Route::post('/{session}/step-complete', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'stepComplete'])
                    ->middleware('throttle:30,1');
                Route::post('/{session}/mistakes', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'storeMistake'])
                    ->middleware('throttle:60,1');
                Route::post('/{session}/finish', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'finish']);
                Route::post('/{session}/interrupt', [\App\Http\Controllers\Api\V1\Vr\WebxrSessionController::class, 'interrupt']);
            });

            // Status & Readiness
            Route::get('/status', [\App\Http\Controllers\Api\V1\Vr\VrStatusController::class, 'status']);
            Route::get('/scenes/{sceneSlug}/readiness', [\App\Http\Controllers\Api\V1\Vr\VrStatusController::class, 'sceneReadiness']);
            Route::get('/modules/{moduleSlug}/launch-readiness', [\App\Http\Controllers\Api\V1\Vr\VrStatusController::class, 'launchReadiness']);
            Route::get('/readiness/{moduleId}', [\App\Http\Controllers\Api\V1\Vr\VrStatusController::class, 'readiness']);
        });

        // PharmAI (App Side) - Optimized for Flutter
        Route::prefix('ai')->group(function () {
            Route::prefix('conversations')->group(function () {
                Route::get('/', [PharmaiChatController::class, 'index']);
                Route::post('/', [PharmaiChatController::class, 'store']);
                Route::get('/{conversation}', [PharmaiChatController::class, 'show']);
                Route::post('/{conversation}/messages', [PharmaiChatController::class, 'sendMessage'])
                    ->middleware('throttle:30,1');
            });
            Route::post('/chat', [PharmaiChatController::class, 'statelessChat'])
                ->middleware('throttle:30,1');
        });

        // Phase 6 & 7: Analytics, Reporting & Leaderboards
        Route::prefix('analytics')->group(function () {
            Route::get('/overview', [AnalyticsController::class, 'overview']);
            Route::get('/achievements', [AnalyticsController::class, 'achievements']);
            Route::get('/sessions/{analytics}', [AnalyticsController::class, 'sessionDetail']);
            
            // Leaderboards
            Route::get('/leaderboard/global', [\App\Http\Controllers\Api\V1\Analytics\LeaderboardController::class, 'global']);
            Route::get('/leaderboard/modules/{module:slug}', [\App\Http\Controllers\Api\V1\Analytics\LeaderboardController::class, 'module']);
            
            // Unified Progress
            Route::get('/user/progress', [\App\Http\Controllers\Api\V1\Analytics\LeaderboardController::class, 'userProgress']);
        });

        // Trusted Source AI Assistant (Student Chat & VR Guide)
        Route::prefix('ai-assistant')->group(function () {
            Route::post('/chat/start', [AiChatController::class, 'start'])
                ->middleware('throttle:30,1');
            Route::post('/chat/ask', [AiChatController::class, 'ask'])
                ->middleware('throttle:30,1');
            Route::get('/chat/sessions', [AiChatController::class, 'sessions']);
            Route::get('/chat/sessions/{session}', [AiChatController::class, 'showSession']);
            Route::get('/chat/sessions/{session}/messages', [AiChatController::class, 'messages']);

            Route::get('/avatar/profiles', [AiAvatarGuideController::class, 'profiles']);
            Route::post('/avatar/guide', [AiAvatarGuideController::class, 'guide'])
                ->middleware('throttle:30,1');
            Route::post('/avatar/ask', [AiAvatarGuideController::class, 'ask'])
                ->middleware('throttle:30,1');
            Route::get('/avatar/scenes/{sceneKey}/prompts', [AiAvatarGuideController::class, 'scenePrompts']);
        });

        // Admin Dashboard MVP
        Route::get('/admin/dashboard/summary', AdminDashboardSummaryController::class)
            ->middleware('admin.dashboard');

        // Admin Users and Roles MVP
        Route::prefix('admin/users')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminUserController::class, 'index']);
            Route::get('/{user}', [AdminUserController::class, 'show']);
            Route::patch('/{user}/role', [AdminUserController::class, 'updateRole']);
        });

        // Admin Cohorts and Instructor Scoping MVP
        Route::prefix('admin/cohorts')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminCohortController::class, 'index']);
            Route::post('/', [AdminCohortController::class, 'store']);
            Route::get('/{cohort}', [AdminCohortController::class, 'show']);
            Route::patch('/{cohort}', [AdminCohortController::class, 'update']);
            Route::get('/{cohort}/members', [AdminCohortController::class, 'members']);
            Route::post('/{cohort}/members', [AdminCohortController::class, 'addMember']);
            Route::delete('/{cohort}/members/{user}', [AdminCohortController::class, 'removeMember']);
        });

        // Admin Modules and Scenes Management MVP
        Route::prefix('admin/modules')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminModuleController::class, 'index']);
            Route::get('/{module}', [AdminModuleController::class, 'show']);
            Route::patch('/{module}', [AdminModuleController::class, 'update']);
        });

        Route::prefix('admin/scenes')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminSceneController::class, 'index']);
            Route::get('/{scene}', [AdminSceneController::class, 'show']);
            Route::patch('/{scene}', [AdminSceneController::class, 'update']);
        });

        // Admin Question Bank and Assessment Management MVP
        Route::prefix('admin/assessments')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminAssessmentController::class, 'index']);
            Route::get('/{assessment}', [AdminAssessmentController::class, 'show']);
            Route::patch('/{assessment}', [AdminAssessmentController::class, 'update']);
        });

        Route::prefix('admin/questions')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminQuestionController::class, 'index']);
            Route::post('/', [AdminQuestionController::class, 'store']);
            Route::get('/{question}', [AdminQuestionController::class, 'show']);
            Route::patch('/{question}', [AdminQuestionController::class, 'update']);
        });

        // Admin Attempts and Scores Monitoring MVP
        Route::prefix('admin/attempts')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminAttemptController::class, 'index']);
            Route::get('/{attempt}', [AdminAttemptController::class, 'show']);
        });

        Route::get('admin/scores/summary', [AdminAttemptController::class, 'summary'])
            ->middleware('admin.dashboard');

        // Admin Reports and Export MVP
        Route::prefix('admin/reports')->middleware('admin.dashboard')->group(function () {
            Route::get('/learning-outcomes', [AdminReportController::class, 'learningOutcomes']);
            Route::get('/student-performance', [AdminReportController::class, 'studentPerformance']);
            Route::get('/student-performance/export.csv', [AdminReportController::class, 'exportStudentPerformance']);
        });

        // Admin Certificate and Completion Management MVP
        Route::prefix('admin/completions')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminCompletionCertificateController::class, 'completions']);
            Route::get('/{user}', [AdminCompletionCertificateController::class, 'completionDetail']);
        });

        Route::prefix('admin/certificates')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminCompletionCertificateController::class, 'certificates']);
            Route::get('/eligibility', [AdminCompletionCertificateController::class, 'certificateEligibility']);
        });

        // Admin Security Audit Log MVP
        Route::prefix('admin/audit-logs')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminAuditLogController::class, 'index']);
            Route::get('/{auditLog}', [AdminAuditLogController::class, 'show']);
        });

        // Admin VR Scene Content CMS
        Route::prefix('admin/vr-scene-contents')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminVrSceneContentController::class, 'index']);
            Route::post('/', [AdminVrSceneContentController::class, 'store']);
            Route::get('/{content}', [AdminVrSceneContentController::class, 'show']);
            Route::patch('/{content}', [AdminVrSceneContentController::class, 'update']);
        });

        // Admin VR Scene Layout Composer Foundation
        Route::prefix('admin/vr-scene-layouts')->middleware('admin.dashboard')->group(function () {
            Route::get('/', [AdminVrSceneLayoutController::class, 'index']);
            Route::post('/', [AdminVrSceneLayoutController::class, 'store']);
            Route::get('/{vrSceneLayout}', [AdminVrSceneLayoutController::class, 'show']);
            Route::put('/{vrSceneLayout}', [AdminVrSceneLayoutController::class, 'update']);
            Route::post('/{vrSceneLayout}/publish', [AdminVrSceneLayoutController::class, 'publish']);
            Route::post('/{vrSceneLayout}/archive', [AdminVrSceneLayoutController::class, 'archive']);
        });

        // Admin AI Management (Inside V1 for now, or separate prefix if preferred)
        Route::prefix('admin/ai')->middleware(['admin'])->group(function () {
            Route::apiResource('knowledge-sources', AiKnowledgeSourceController::class);
            Route::post('knowledge-sources/{source}/reprocess', [AiKnowledgeSourceController::class, 'reprocess']);
            Route::patch('knowledge-sources/{source}/toggle', [AiKnowledgeSourceController::class, 'toggleActive']);

            Route::apiResource('avatars', AiAvatarProfileController::class);
            Route::patch('avatars/{profile}/toggle', [AiAvatarProfileController::class, 'toggleActive']);
            
            Route::apiResource('scene-prompts', AiAvatarScenePromptController::class);
        });
    });

    // Phase 4: VR Backend (Headset Side - Device Token Required, Public Route)
    Route::prefix('vr')->group(function () {
        // Headset Specific (Pairing, Heartbeat, Sessions)
        Route::prefix('headset')->group(function () {
            Route::post('/pair', [\App\Http\Controllers\Api\V1\Vr\VrPairingController::class, 'pair'])
                ->middleware('throttle:5,1'); // Rate limit 5 attempts per minute
            Route::post('/heartbeat', [\App\Http\Controllers\Api\V1\Vr\VrDeviceController::class, 'heartbeat'])
                ->middleware('throttle:60,1');
            Route::post('/unpair', [\App\Http\Controllers\Api\V1\Vr\VrDeviceController::class, 'unpair']);
            
            // Session Lifecycle (Uses Device Access Token validation internally)
            Route::prefix('sessions')->group(function () {
                Route::post('/start', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'headsetStart']);
                Route::put('/{session}/progress', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'updateProgress']);
                Route::post('/{session}/step-complete', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'stepComplete'])->middleware('throttle:60,1');
                Route::post('/{session}/complete', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'completeSession']);
                Route::post('/{session}/interrupt', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'interruptSession']);
                Route::post('/{session}/events', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'storeEvent'])
                    ->middleware('throttle:60,1');
                Route::post('/{session}/quiz-events', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'storeQuizEvent'])
                    ->middleware('throttle:20,1');
                Route::post('/{session}/stage-results', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'storeStageResult'])
                    ->middleware('throttle:20,1');
                Route::post('/{session}/hint-logs', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'storeHintLog'])
                    ->middleware('throttle:60,1');
                Route::post('/{session}/unified-events', [\App\Http\Controllers\Api\V1\Vr\VrSessionController::class, 'storeUnifiedEvent'])
                    ->middleware('throttle:60,1');
            });

        });

        // VR AI Guided Intelligence
        Route::prefix('ai')->middleware(['auth:sanctum', EnsureActiveApiAccount::class, 'throttle:60,1'])->group(function () {
            Route::post('/hint', [VrAiController::class, 'generateHint']);
            Route::post('/reminder', [VrAiController::class, 'generateReminder']);
            Route::post('/feedback', [VrAiController::class, 'generateFeedback']);
        });

        // Scene Registry (Public Access for Terminals)
        Route::prefix('scenes')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\V1\Vr\SceneController::class, 'index']);
            Route::get('/{slug}', [\App\Http\Controllers\Api\V1\Vr\SceneController::class, 'show']);
            Route::get('/{slug}/steps', [\App\Http\Controllers\Api\V1\Vr\SceneController::class, 'steps']);
            Route::get('/{sceneSlug}/layout', [VrSceneLayoutController::class, 'show']);
            Route::get('/{sceneSlug}/content', [VrSceneContentController::class, 'index']);
        });

        // Legacy/Alias for compatibility
        Route::post('/pairings/confirm', [\App\Http\Controllers\Api\V1\Vr\VrPairingController::class, 'confirmPairing']);
    });
});
