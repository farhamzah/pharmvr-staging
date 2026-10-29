@extends('layouts.admin')

@section('header')
<div class="flex flex-col gap-1">
    <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-[0.3em] text-text-tertiary opacity-60 italic">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Intelligence</a>
        <span class="text-primary/30">/</span>
        <span class="text-white">Neural Analytics</span>
    </div>
    <h1 class="text-2xl font-black text-white tracking-tight font-display uppercase italic">Neural Analytics</h1>
</div>
@endsection

@section('content')
<div class="space-y-8">
    <!-- Stat Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @foreach($interactionStats as $stat)
        <div class="bg-surface p-8 rounded-4xl border border-divider shadow-premium hover:border-primary/30 transition-all group">
            <p class="text-[10px] font-black text-text-tertiary uppercase tracking-[0.3em] mb-2">{{ str_replace('_', ' ', strtoupper($stat->interaction_type)) }}</p>
            <div class="flex items-end justify-between">
                <p class="text-3xl font-black text-white leading-none font-display italic tracking-tight">{{ $stat->count }}</p>
            </div>
        </div>
        @endforeach
        @if($interactionStats->isEmpty())
        <div class="bg-surface p-8 rounded-4xl border border-divider shadow-premium col-span-3 text-center text-text-tertiary opacity-50 italic uppercase tracking-widest font-black text-[10px]">No interaction data available.</div>
        @endif
    </div>

    <!-- Recent Interactions -->
    <div class="bg-surface rounded-4xl border border-divider shadow-premium overflow-hidden">
        <div class="p-8 border-b border-divider flex items-center justify-between bg-surface-light/30">
            <div>
                <h3 class="font-black text-white text-xl tracking-tight">Operational Feed</h3>
                <p class="text-xs text-text-tertiary font-bold uppercase tracking-widest mt-1 opacity-60">Monitoring AI behavior and safety responses</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-surface-light/50 text-[10px] font-black text-text-tertiary uppercase tracking-[0.3em] border-b border-divider">
                    <tr>
                        <th class="px-8 py-5">User</th>
                        <th class="px-8 py-5">Interaction</th>
                        <th class="px-8 py-5">Efficiency</th>
                        <th class="px-8 py-5">Safety</th>
                        <th class="px-8 py-5 text-right">Activity</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider/50">
                    @forelse($recentInteractions as $log)
                    <tr class="hover:bg-primary/5 transition-all duration-300 group">
                        <td class="px-8 py-6">
                            <a href="{{ route('admin.reporting.user-report', $log->user) }}" class="group/link">
                                <div class="text-sm font-bold text-white group-hover/link:text-primary transition-colors">{{ $log->user->name }}</div>
                                <div class="text-[10px] text-text-tertiary font-mono opacity-50">{{ $log->interaction_type }}</div>
                            </a>
                        </td>
                        <td class="px-8 py-6">
                            <div class="text-[10px] font-black text-text-tertiary uppercase tracking-[0.2em] leading-tight">
                                <span class="text-white">{{ $log->model_name }}</span><br>
                                <span class="text-primary tracking-widest italic opacity-70">{{ $log->provider_name }}</span>
                            </div>
                        </td>
                        <td class="px-8 py-6">
                            <div class="text-sm font-black text-white italic font-display">{{ $log->latency_ms }}<span class="text-[10px] font-mono opacity-50 ml-1">ms</span></div>
                            <div class="text-[10px] font-black text-primary bg-primary/5 border border-primary/10 px-2 py-0.5 rounded-full w-fit uppercase tracking-widest mt-1 inline-block">{{ $log->total_tokens }} tokens</div>
                        </td>
                        <td class="px-8 py-6">
                            @if($log->is_safe_response)
                                <span class="px-4 py-1.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-full text-[9px] font-black uppercase tracking-[0.2em]">Safe</span>
                            @else
                                <span class="px-4 py-1.5 bg-red-500/10 text-red-500 border border-red-500/20 rounded-full text-[9px] font-black uppercase tracking-[0.2em]">Flagged</span>
                            @endif
                        </td>
                        <td class="px-8 py-6 text-right text-[10px] font-bold text-text-tertiary uppercase tracking-widest opacity-60 italic">
                            {{ $log->created_at->diffForHumans() }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-8 py-16 text-center text-text-tertiary font-black uppercase tracking-[0.4em] opacity-30 italic text-[10px]">No AI interaction logs found.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <section class="studio-card p-6">
        <h3 class="text-lg font-bold">AI analytics scope</h3>
        <p class="mt-2 text-sm text-text-secondary">The usage counts and recent interactions above come from recorded AI usage logs. Latency and safety rates are unavailable because this report has no measured backend fields for them.</p>
    </section></div>
@endsection
