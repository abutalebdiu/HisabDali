{{-- M64 Which days. Needs $period, $to (route name), $keep (other filters). Added by hand (batch 38). --}}
<div class="mb-4 space-y-2 text-sm print:hidden">
    <div class="flex flex-wrap gap-2">@foreach (['this_month', 'last_month', 'this_year', 'this_fy'] as $p)<a href="{{ route($to, $keep + ['period' => $p]) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $period->preset === $p, 'border-gray-200 bg-white text-gray-600' => $period->preset !== $p])>{{ __('reports.presets.'.$p) }}</a>@endforeach</div>
    <details @if ($period->preset === 'custom' || $period->error) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('reports.presets.custom') }}</summary>
        <form method="GET" action="{{ route($to) }}" class="mt-2 grid max-w-xl grid-cols-2 items-end gap-3 sm:grid-cols-3"><input type="hidden" name="period" value="custom">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" /><x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" /><button type="submit" class="btn-secondary justify-center">{{ __('build_goods.show') }}</button></form>
        @if ($period->error)<p class="error" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    </details>
</div>
<p class="mb-3 text-sm text-gray-600">{{ $period->label() }}</p>
