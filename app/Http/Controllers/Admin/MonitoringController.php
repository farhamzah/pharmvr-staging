<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VrSession;
use App\Models\VrAiInteraction;
use App\Models\PharmaiConversation;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    /**
     * Display VR sessions.
     */
    public function vrSessions(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'status' => 'nullable|in:starting,playing,completed,failed,interrupted',
            'sort' => 'nullable|in:newest,oldest',
        ]);
        $query = VrSession::with(['user', 'scene', 'trainingModule', 'device', 'runtimeVersion']);
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('id', is_numeric($term) ? (int) $term : -1)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$term}%"));
            });
        }
        if (!empty($filters['status'])) {
            $query->where('session_status', $filters['status']);
        }
        $sessions = $query->orderBy('started_at', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')
            ->paginate(15)->withQueryString();
        return view('admin.monitoring.vr-sessions', compact('sessions'));
    }

    /**
     * Display AI interactions.
     */
    public function aiInteractions()
    {
        $interactions = VrAiInteraction::with(['user', 'vrSession'])->latest()->paginate(15);
        $conversations = PharmaiConversation::with('user')->latest()->paginate(15);
        
        return view('admin.monitoring.ai-interactions', compact('interactions', 'conversations'));
    }

    /**
     * Display student progress matrix.
     */
    public function studentProgress(Request $request)
    {
        $filters = $request->validate(['search' => 'nullable|string|max:120']);
        $query = \App\Models\User::whereHas('roles', function($q) {
            $q->where('name', 'student');
        })->with(['trainingProgress.trainingModule']);
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");
            });
        }
        $users = $query->orderBy('name')->paginate(15)->withQueryString();

        $modules = \App\Models\TrainingModule::where('is_active', true)->get();

        return view('admin.monitoring.student-progress', compact('users', 'modules'));
    }

    /**
     * Show details of a specific session.
     */
    public function vrSessionDetail(VrSession $session)
    {
        $session->load(['user', 'scene', 'trainingModule', 'device', 'runtimeVersion']);
        $aiInteractions = VrAiInteraction::where('vr_session_id', $session->id)
            ->latest()->limit(20)->get();
        return view('admin.monitoring.vr-session-detail', compact('session', 'aiInteractions'));
    }
}
