{{-- M70.04 Everything, a preset or two days. Needs $period (null = from the start) and $url. Added by hand (batch 42). --}}
@php $today = now('Asia/Dhaka')->toDateString(); $chip = fn (bool $on) => 'rounded-full border px-3 py-1 '.($on ? 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'); @endphp
<div class="mb-3 space-y-2 text-sm print:hidden" role="group" aria-label="{{ __('livestock_books.pick_period') }}">
    <div class="flex flex-wrap gap-2">@foreach (['this_month', 'last_month', 'this_year', 'this_fy'] as $p)@if (in_array($p, \App\Modules\Reports\Support\ReportPeriod::presets(), true))<a href="{{ $url.'?period='.$p }}" class="{{ $chip($period?->preset === $p) }}">{{ __('reports.presets.'.$p) }}</a>@endif @endforeach<a href="{{ $url.'?period=all' }}" class="{{ $chip($period === null) }}">{{ __('factory_costs.all_time') }}</a></div>
    <details @if ($period?->preset === 'custom' || $period?->error) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('reports.presets.custom') }}</summary>
        <form method="GET" action="{{ $url }}" class="mt-2 grid max-w-xl grid-cols-2 items-end gap-3 sm:grid-cols-3"><input type="hidden" name="period" value="custom">
            <x-form.date name="from" :label="__('reports.from')" :value="$period?->from->toDateString()" :max="$today" /><x-form.date name="to" :label="__('reports.to')" :value="$period?->to->toDateString() ?? $today" :max="$today" /><button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('reports.presets.custom') }}</button></form></details>
    @if ($period?->error)<p class="text-red-700" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    <p class="text-gray-600">{{ $period?->label() ?? __('factory_costs.all_time') }}</p>
</div>
