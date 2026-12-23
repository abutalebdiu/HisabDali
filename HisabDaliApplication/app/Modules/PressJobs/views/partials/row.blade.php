{{-- M46.01 One job in a list. No price. Needs $job. Added by hand (batch 28). --}}
@php use App\Support\Display; @endphp
<li><a href="{{ route('panel.press_jobs.show', $job) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="block font-medium text-emerald-800">{{ $job->name }} @if ($job->urgent)<span class="rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">{{ __('press_jobs.urgent') }}</span>@endif</span>
        <span class="block text-sm text-gray-600">{{ $job->number() }} · {{ $job->customer_name }} · {{ __('press_estimates.pieces', ['n' => Display::number($job->quantity)]) }}</span></span>
    <span class="shrink-0 text-right text-sm"><span class="block">{{ $job->stateLabel() }}</span><span @class(['block', 'font-medium text-red-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ $job->delivered_on ? Display::date($job->delivered_on) : $job->dueText() }}</span></span>
</a></li>
