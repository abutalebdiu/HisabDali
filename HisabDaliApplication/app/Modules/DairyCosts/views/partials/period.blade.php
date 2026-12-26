{{-- M58.04 Which days: a preset or two dates. Needs $period, $url (route without a query); $keep (more of the query to keep, batch 36). Added by hand (batch 35). --}}
@php $keep ??= []; $today = now('Asia/Dhaka')->toDateString(); $on = 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium'; $off = 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'; @endphp
<div class="mb-3 space-y-2 text-sm print:hidden" role="group" aria-label="{{ __('dairy_costs.pick') }}">
    <div class="flex flex-wrap gap-2">@foreach (['this_month', 'last_month', 'this_year', 'this_fy'] as $p)<a href="{{ $url.'?'.http_build_query(['period' => $p] + $keep) }}" @class(['rounded-full border px-3 py-1.5', $on => $period->preset === $p, $off => $period->preset !== $p])>{{ __('reports.presets.'.$p) }}</a>@endforeach</div>
    <details @if ($period->preset === 'custom' || $period->error) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('dairy_costs.custom') }}</summary>
        <form method="GET" action="{{ $url }}" class="mt-2 grid max-w-xl grid-cols-2 items-end gap-3 sm:grid-cols-3"><input type="hidden" name="period" value="custom">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" :max="$today" /><x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" :max="$today" /><button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('dairy_costs.health.see') }}</button></form></details>
    @if ($period->error)<p class="text-red-700" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    <p class="font-medium text-gray-700">{{ $period->label() }}</p>
</div>
