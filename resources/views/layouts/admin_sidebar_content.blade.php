<div class="border-b border-divider px-6 py-7">
    <a href="{{ route('admin.dashboard') }}" class="block text-xl font-bold tracking-tight text-text-primary">PharmVR <span class="text-primary">Studio</span></a>
    <p class="mt-1 text-xs text-text-secondary">Learning administration</p>
</div>
<nav class="flex-1 overflow-y-auto px-4 py-5 text-sm" aria-label="Studio navigation">
    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Overview</p>
    <a class="studio-nav-link mb-5 block rounded-xl px-3 py-2.5" href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Learning</p>
    <div class="mb-5 space-y-1">
        <div class="flex items-center justify-between px-3 py-2 text-text-secondary"><span>Curriculum / OBE</span><span class="studio-badge">Planned</span></div>
        @can('manage-content')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.education.index') }}" @if(request()->routeIs('admin.education.*')) aria-current="page" @endif>Modules</a>
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.videos.index') }}" @if(request()->routeIs('admin.videos.*')) aria-current="page" @endif>Materials</a>
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.assessments.index') }}" @if(request()->routeIs('admin.assessments.*')) aria-current="page" @endif>Assessments</a>
        @endcan
        <div class="flex items-center justify-between px-3 py-2 text-text-secondary"><span>Learning Journey</span><span class="studio-badge">Planned</span></div>
    </div>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Simulation</p>
    <div class="mb-5 space-y-1">
        @if(auth()->user()?->isAdmin())
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.vr-scene-contents.index') }}" @if(request()->routeIs('admin.vr-scene-contents.*')) aria-current="page" @endif>VR Scene Contents</a>
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.vr-scene-layouts.index') }}" @if(request()->routeIs('admin.vr-scene-layouts.*')) aria-current="page" @endif>VR Scene Layouts</a>
        @endif
        @can('view-monitoring')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.vr-devices.index') }}" @if(request()->routeIs('admin.vr-devices.*')) aria-current="page" @endif>VR devices</a>
        @endcan
        <div class="flex items-center justify-between px-3 py-2 text-text-secondary"><span>Scenario / Versions</span><span class="studio-badge">Planned</span></div>
    </div>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Students</p>
    <div class="mb-5 space-y-1">
        @can('manage-users')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.users.index', ['role' => 'student']) }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>Students</a>
        @endcan
        @can('view-monitoring')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.monitoring.vr') }}" @if(request()->routeIs('admin.monitoring.vr*')) aria-current="page" @endif>VR sessions</a>
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.monitoring.progress') }}" @if(request()->routeIs('admin.monitoring.progress')) aria-current="page" @endif>Progress</a>
        @endcan
    </div>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Analytics</p>
    <div class="mb-5 space-y-1">
        <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.advanced-reports.hub') }}" @if(request()->routeIs('admin.advanced-reports.*')) aria-current="page" @endif>Learning &amp; VR analytics</a>
        <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.reporting.assessments') }}" @if(request()->routeIs('admin.reporting.assessments*')) aria-current="page" @endif>Assessment analytics</a>
    </div>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">Knowledge</p>
    <div class="mb-5 space-y-1">
        @can('manage-content')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.documents.index') }}" @if(request()->routeIs('admin.documents.*')) aria-current="page" @endif>Documents</a>
        @endcan
        <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.ai.sources.index') }}" @if(request()->routeIs('admin.ai.sources.*')) aria-current="page" @endif>Knowledge base</a>
        <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.ai.dashboard') }}" @if(request()->routeIs('admin.ai.dashboard')) aria-current="page" @endif>VIRA</a>
    </div>

    <p class="px-3 pb-2 text-xs font-bold uppercase tracking-wider text-text-tertiary">System</p>
    <div class="space-y-1">
        @can('manage-users')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.users.index') }}">Users &amp; roles</a>
        @endcan
        @can('manage-system')
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.settings.index') }}" @if(request()->routeIs('admin.settings.*')) aria-current="page" @endif>Settings</a>
            <a class="studio-nav-link block rounded-xl px-3 py-2.5" href="{{ route('admin.audit-logs.index') }}" @if(request()->routeIs('admin.audit-logs.*')) aria-current="page" @endif>Audit log</a>
        @endcan
    </div>
</nav>
<div class="border-t border-divider px-6 py-4 text-xs text-text-secondary">Academic operations · PharmVR</div>
