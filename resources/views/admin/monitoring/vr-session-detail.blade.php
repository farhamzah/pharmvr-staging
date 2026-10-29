@extends('layouts.admin')
@section('header', 'VR session #'.$session->id)
@section('content')
<a class="mb-6 inline-block text-sm font-semibold text-primary" href="{{ route('admin.monitoring.vr') }}">← All VR sessions</a>
<div class="grid gap-6 lg:grid-cols-3">
    <section class="studio-card p-6 lg:col-span-2">
        <h2 class="text-lg font-bold">Session record</h2>
        <dl class="mt-5 grid gap-5 sm:grid-cols-2">
            @foreach([
                ['Learner', $session->user?->name ?? 'Unknown learner'],
                ['Scene', $session->scene?->title ?? 'Not recorded'],
                ['Module', $session->trainingModule?->title ?? 'Not recorded'],
                ['Status', ucfirst($session->session_status)],
                ['Started', $session->started_at?->format('d M Y, H:i:s') ?? 'Not recorded'],
                ['Ended', $session->completed_at?->format('d M Y, H:i:s') ?? 'Not recorded'],
                ['Device', $session->device?->device_name ?? 'Not recorded'],
                ['Platform', $session->platform ?? 'Not recorded'],
                ['Runtime package', $session->runtimeVersion?->package_version ?? 'Not captured'],
                ['Runtime scene version', $session->runtimeVersion?->scene_version ?? 'Not captured'],
            ] as [$label, $value])
                <div><dt class="text-xs font-semibold uppercase tracking-wide text-text-tertiary">{{ $label }}</dt><dd class="mt-1 font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </section>
    <section class="studio-card p-6">
        <h2 class="text-lg font-bold">Evidence summary</h2>
        <p class="mt-3 text-sm text-text-secondary">Backend completion verification</p>
        <p class="mt-1 font-semibold">{{ $session->completion_verified_at ? 'Verified at '.$session->completion_verified_at->format('d M Y, H:i') : 'No verified completion recorded' }}</p>
        <p class="mt-5 text-sm text-text-secondary">Score provenance</p>
        <p class="mt-1 font-semibold">{{ $session->score_provenance ?? 'Not recorded' }}</p>
        <p class="mt-5 border-t border-divider pt-5 text-sm text-text-secondary">Session status, progress percentage and AI interactions are telemetry. They do not establish mastery or accepted evidence.</p>
    </section>
</div>
<section class="studio-card mt-6 overflow-hidden">
    <div class="border-b border-divider px-6 py-5"><h2 class="text-lg font-bold">AI interaction telemetry</h2><p class="text-sm text-text-secondary">Latest {{ $aiInteractions->count() }} recorded interactions</p></div>
    <div class="divide-y divide-divider">
        @forelse($aiInteractions as $interaction)
            <div class="px-6 py-4"><p class="text-sm font-medium">{{ $interaction->created_at?->format('d M Y, H:i') }}</p><p class="mt-1 text-sm text-text-secondary">{{ $interaction->display_text ?? $interaction->output_text }}</p></div>
        @empty
            <p class="px-6 py-7 text-sm text-text-secondary">No AI interaction telemetry recorded.</p>
        @endforelse
    </div>
</section>
@endsection
