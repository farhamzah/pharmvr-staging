@extends('layouts.admin')
@section('header', 'Dashboard')

@section('content')
<div class="mb-8">
    <p class="text-sm text-text-secondary">Current activity from the Laravel learning and VR records.</p>
</div>
<div class="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
    @foreach([
        ['Learners', $learnerCount, 'Registered student accounts'],
        ['Active VR sessions', $activeVrSessions, 'Activity within 15 minutes'],
        ['VR stages completed', $completedVrStages, 'Recorded progress states'],
        ['Assessment attempts', $assessmentAttempts, 'All recorded attempts'],
    ] as [$label, $value, $note])
        <section class="studio-card p-6">
            <p class="text-sm font-semibold text-text-secondary">{{ $label }}</p>
            <p class="mt-3 text-3xl font-bold tabular-nums text-text-primary">{{ number_format($value) }}</p>
            <p class="mt-2 text-xs text-text-tertiary">{{ $note }}</p>
        </section>
    @endforeach
</div>

<div class="grid gap-6 xl:grid-cols-3">
    <section class="studio-card overflow-hidden xl:col-span-2">
        <div class="flex items-center justify-between border-b border-divider px-6 py-5">
            <div><h2 class="text-lg font-bold">Recent VR sessions</h2><p class="text-sm text-text-secondary">Session status is separate from learning mastery.</p></div>
            @can('view-monitoring')<a class="text-sm font-semibold text-primary" href="{{ route('admin.monitoring.vr') }}">View all</a>@endcan
        </div>
        <div class="overflow-x-auto">
            <table class="studio-table">
                <thead><tr><th>Learner</th><th>Scene / module</th><th>Started</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($recentVrSessions as $session)
                    <tr>
                        <td class="font-medium">{{ $session->user?->name ?? 'Unknown learner' }}</td>
                        <td>{{ $session->scene?->title ?? $session->trainingModule?->title ?? 'Not recorded' }}</td>
                        <td>{{ $session->started_at?->format('d M Y, H:i') ?? 'Not recorded' }}</td>
                        <td><span class="studio-badge">{{ str_replace('_', ' ', ucfirst($session->session_status)) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-text-secondary">No VR sessions recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="studio-card overflow-hidden">
        <div class="border-b border-divider px-6 py-5">
            <h2 class="text-lg font-bold">Recent assessments</h2>
            <p class="text-sm text-text-secondary">Official attempt results from Laravel.</p>
        </div>
        <div class="divide-y divide-divider">
            @forelse($recentAttempts as $attempt)
                <div class="px-6 py-4">
                    <p class="font-semibold">{{ $attempt->user?->name ?? 'Unknown learner' }}</p>
                    <p class="text-sm text-text-secondary">{{ $attempt->assessment?->title ?? 'Assessment unavailable' }}</p>
                    <p class="mt-1 text-xs text-text-tertiary">Status: {{ ucfirst($attempt->status) }} · Result: {{ $attempt->completed_at ? ($attempt->passed ? 'Passed' : 'Not passed') : 'Pending' }}</p>
                </div>
            @empty
                <p class="px-6 py-8 text-sm text-text-secondary">No assessment attempts recorded.</p>
            @endforelse
        </div>
    </section>
</div>
<div class="mt-6 rounded-xl border border-divider bg-surface-light px-5 py-4 text-sm text-text-secondary">
    Completion, assessment result and mastery are distinct. Content validation and OBE authoring require approved contracts before Studio can manage them.
</div>
@endsection
