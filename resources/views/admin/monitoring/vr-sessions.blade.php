@extends('layouts.admin')
@section('header', 'VR sessions')
@section('content')
<section class="studio-card overflow-hidden">
    <div class="border-b border-divider px-6 py-5">
        <h2 class="text-lg font-bold">Session history</h2>
        <p class="text-sm text-text-secondary">Session activity and accepted completion evidence are separate records.</p>
        <form method="GET" class="mt-5 flex flex-wrap items-end gap-3">
            <label class="text-sm font-medium">Search learner or session ID
                <input class="studio-field mt-1 block min-w-64" type="search" name="search" value="{{ request('search') }}" placeholder="Name or ID">
            </label>
            <label class="text-sm font-medium">Status
                <select class="studio-field mt-1 block" name="status">
                    <option value="">All statuses</option>
                    @foreach(['starting', 'playing', 'completed', 'failed', 'interrupted'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium">Sort
                <select class="studio-field mt-1 block" name="sort">
                    <option value="newest" @selected(request('sort') !== 'oldest')>Newest</option>
                    <option value="oldest" @selected(request('sort') === 'oldest')>Oldest</option>
                </select>
            </label>
            <button class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white" type="submit">Apply</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="studio-table">
            <thead><tr><th>Session</th><th>Learner</th><th>Scene</th><th>Started / ended</th><th>Status</th><th>Device / runtime</th><th>Evidence</th></tr></thead>
            <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td><a class="font-semibold text-primary" href="{{ route('admin.monitoring.vr.detail', $session) }}">#{{ $session->id }}</a></td>
                        <td>{{ $session->user?->name ?? 'Unknown learner' }}</td>
                        <td>{{ $session->scene?->title ?? $session->trainingModule?->title ?? 'Not recorded' }}</td>
                        <td class="text-sm">{{ $session->started_at?->format('d M Y H:i') ?? 'Not recorded' }}<br><span class="studio-muted">{{ $session->completed_at?->format('d M Y H:i') ?? 'No end recorded' }}</span></td>
                        <td><span class="studio-badge">{{ ucfirst($session->session_status) }}</span></td>
                        <td class="text-sm">{{ $session->device?->device_name ?? $session->platform ?? 'Not recorded' }}<br><span class="studio-muted">{{ $session->runtimeVersion?->package_version ?? 'Runtime not captured' }}</span></td>
                        <td class="text-sm">{{ $session->completion_verified_at ? 'Backend verified' : 'No verified completion' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="studio-muted">{{ request()->hasAny(['search', 'status']) ? 'No sessions match these filters.' : 'No VR sessions recorded.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($sessions->hasPages())<div class="border-t border-divider px-6 py-4">{{ $sessions->links() }}</div>@endif
</section>
@endsection
