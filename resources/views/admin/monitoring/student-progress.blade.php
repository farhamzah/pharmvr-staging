@extends('layouts.admin')
@section('header', 'Student progress')
@section('content')
<section class="studio-card overflow-hidden">
    <div class="border-b border-divider px-6 py-5">
        <h2 class="text-lg font-bold">Learning progress by module</h2>
        <p class="text-sm text-text-secondary">Pretest completion, VR completion and posttest passing are distinct backend states. No mastery inference is shown.</p>
        <form method="GET" class="mt-5 flex gap-3">
            <label class="sr-only" for="student-search">Search students</label>
            <input id="student-search" class="studio-field min-w-64" type="search" name="search" value="{{ request('search') }}" placeholder="Search name or email">
            <button class="rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-white">Search</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="studio-table">
            <thead><tr><th>Student</th>@foreach($modules as $module)<th>{{ $module->title }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td><a class="font-semibold text-primary" href="{{ route('admin.reporting.user-report', $user) }}">{{ $user->name }}</a><br><span class="text-xs studio-muted">{{ $user->email }}</span></td>
                        @foreach($modules as $module)
                            @php($progress = $user->trainingProgress->firstWhere('training_module_id', $module->id))
                            <td class="text-xs">
                                @if($progress)
                                    <div>Pretest: <strong>{{ ucfirst($progress->pre_test_status ?? 'Unknown') }}</strong></div>
                                    <div>VR: <strong>{{ ucfirst($progress->vr_status ?? 'Unknown') }}</strong></div>
                                    <div>Posttest: <strong>{{ ucfirst($progress->post_test_status ?? 'Unknown') }}</strong></div>
                                @else
                                    <span class="studio-muted">No progress recorded</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ $modules->count() + 1 }}" class="studio-muted">{{ request('search') ? 'No students match this search.' : 'No students recorded.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($users->hasPages())<div class="border-t border-divider px-6 py-4">{{ $users->links() }}</div>@endif
</section>
@endsection
