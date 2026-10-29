<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\User;
use App\Models\UserTrainingProgress;
use App\Models\VrSession;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            'learnerCount' => User::where('role', 'student')->count(),
            'activeVrSessions' => VrSession::whereIn('session_status', ['playing', 'starting'])
                ->where('last_activity_at', '>=', now()->subMinutes(15))->count(),
            'completedVrStages' => UserTrainingProgress::where('vr_status', 'completed')->count(),
            'assessmentAttempts' => AssessmentAttempt::count(),
            'recentVrSessions' => VrSession::with(['user', 'scene', 'trainingModule'])
                ->latest('started_at')->take(6)->get(),
            'recentAttempts' => AssessmentAttempt::with(['user', 'assessment'])
                ->latest()->take(5)->get(),
        ]);
    }
}
