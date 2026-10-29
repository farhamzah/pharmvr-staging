@extends('layouts.admin')
@section('header', 'Student detail')

@section('content')
<div class="mb-7 flex flex-wrap items-start justify-between gap-4">
    <div>
        <a href="{{ route('admin.monitoring.progress') }}" class="text-sm font-semibold text-primary">← Student progress</a>
        <h2 class="mt-3 text-2xl font-bold">{{ $user->name }}</h2>
        <p class="text-sm text-text-secondary">{{ $user->email }} · {{ ucfirst($user->status ?? 'Unknown status') }}</p>
    </div>
    <span class="studio-badge">Learner record</span>
</div>
<div class="space-y-6">
    <section class="studio-card overflow-hidden">
        <div class="border-b border-divider px-6 py-5"><h3 class="text-lg font-bold">Learning completion</h3><p class="text-sm text-text-secondary">Backend progress states. Completion does not establish mastery.</p></div>
        <div class="overflow-x-auto"><table class="studio-table">
            <thead><tr><th>Module</th><th>Pretest</th><th>VR stage</th><th>Posttest</th><th>Overall status</th></tr></thead>
            <tbody>
            @forelse($progressRecords as $progress)
                <tr>
                    <td class="font-semibold">{{ $progress->trainingModule?->title ?? 'Module unavailable' }}</td>
                    <td>{{ ucfirst($progress->pre_test_status ?? 'Not recorded') }}</td>
                    <td>{{ ucfirst($progress->vr_status ?? 'Not recorded') }}</td>
                    <td>{{ ucfirst($progress->post_test_status ?? 'Not recorded') }}</td>
                    <td>{{ ucfirst($progress->status ?? 'Not recorded') }} · {{ $progress->completion_percentage ?? 0 }}%</td>
                </tr>
            @empty
                <tr><td colspan="5" class="studio-muted">No learning progress recorded.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="studio-card overflow-hidden">
        <div class="border-b border-divider px-6 py-5"><h3 class="text-lg font-bold">Assessment attempts and results</h3><p class="text-sm text-text-secondary">Official stored result; no frontend pass calculation.</p></div>
        <div class="overflow-x-auto"><table class="studio-table">
            <thead><tr><th>Assessment</th><th>Attempt</th><th>Status</th><th>Score</th><th>Result</th></tr></thead>
            <tbody>
            @forelse($assessmentAttempts as $attempt)
                <tr>
                    <td>{{ $attempt->assessment?->title ?? 'Assessment unavailable' }}</td>
                    <td>#{{ $attempt->id }} · {{ $attempt->created_at?->format('d M Y') }}</td>
                    <td>{{ ucfirst($attempt->status) }}</td>
                    <td>{{ $attempt->score === null ? 'Pending' : $attempt->score }}</td>
                    <td>{{ $attempt->completed_at ? ($attempt->passed ? 'Passed' : 'Not passed') : 'Pending' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="studio-muted">No assessment attempts recorded.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="studio-card overflow-hidden">
        <div class="border-b border-divider px-6 py-5"><h3 class="text-lg font-bold">VR sessions and evidence</h3><p class="text-sm text-text-secondary">Telemetry is separate from accepted completion evidence.</p></div>
        <div class="overflow-x-auto"><table class="studio-table">
            <thead><tr><th>Scene</th><th>Started</th><th>Session</th><th>Accepted evidence</th><th>Runtime</th></tr></thead>
            <tbody>
            @forelse($vrSessions as $session)
                <tr>
                    <td>{{ $session->scene?->title ?? 'Scene not recorded' }}</td>
                    <td>{{ $session->started_at?->format('d M Y, H:i') ?? 'Not recorded' }}</td>
                    <td>@can('view-monitoring')<a class="font-semibold text-primary" href="{{ route('admin.monitoring.vr.detail', $session) }}">#{{ $session->id }}</a>@else #{{ $session->id }} @endcan · {{ ucfirst($session->session_status) }}</td>
                    <td>{{ $session->completion_verified_at ? 'Completion verified by backend' : 'No verified completion recorded' }}</td>
                    <td>{{ $session->runtimeVersion?->package_version ?? 'Not captured' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="studio-muted">No VR sessions recorded.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="rounded-xl border border-divider bg-surface-light p-5 text-sm text-text-secondary">
        <h3 class="font-semibold text-text-primary">Remediation</h3>
        <p class="mt-1">Review incomplete learning stages and official assessment results above. No approved mastery or remediation decision is stored in this view.</p>
    </section>
</div>
@endsection
