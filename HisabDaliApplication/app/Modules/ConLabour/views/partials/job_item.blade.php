{{-- M45.03 A piece of fixed price work in a list. Needs $job, $f (GangJobs::figures of it), $who. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; $share = min(100, intdiv($f['paisa'] * 100, max(1, $job->total_paisa))); @endphp
<li><a href="{{ route('panel.con_labour.job', $job) }}" class="block px-1 py-3 hover:bg-gray-50">
    <span class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block font-medium">{{ $job->what }}</span><span class="block text-sm text-gray-600">@if ($who){{ $job->party?->name }} · @endif{{ $job->project?->name }} · {{ __('con_labour.job_states.'.$job->state) }}</span></span><span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show($job->total_paisa) }}</span>@if ($f['owed'] > 0)<span class="text-rose-700">{{ __('con_labour.jobs.owed') }} {{ Money::show($f['owed']) }}</span>@endif</span></span>
    <span class="mt-1.5 block h-2 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><span class="block h-full rounded-full bg-emerald-500" style="width: {{ $share }}%"></span></span>
    <span class="mt-0.5 block text-xs text-gray-600">{{ __('con_labour.jobs.done') }} {{ Money::show($f['paisa']) }} ({{ \App\Support\Display::number($share) }}%)</span>
</a></li>
