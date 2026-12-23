{{-- M30.02 From the start, a preset, or two days. Needs $period (null: from the start), $url (route without a query), $keep (query to keep). Added by hand (batch 25). --}}
@php $today = now('Asia/Dhaka')->toDateString(); $chip = 'rounded-full border px-3 py-1'; $on = 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium'; $off = 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50'; $join = str_contains($url, '?') ? '&' : '?'; @endphp
<div class="mb-3 space-y-2 text-sm print:hidden" role="group" aria-label="{{ __('livestock_books.pick_period') }}">
    <div class="flex flex-wrap gap-2">
        <a href="{{ $keep === [] ? $url : $url.$join.http_build_query($keep) }}" @class([$chip, $on => $period === null, $off => $period !== null])>{{ __('livestock_books.whole') }}</a>
        @foreach (['this_month', 'last_month', 'this_year', 'this_fy'] as $p)<a href="{{ $url.$join.http_build_query($keep + ['period' => $p]) }}" @class([$chip, $on => $period?->preset === $p, $off => $period?->preset !== $p])>{{ __('reports.presets.'.$p) }}</a>@endforeach
    </div>
    <details @if ($period?->preset === 'custom' || $period?->error) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('reports.presets.custom') }}</summary>
        <form method="GET" action="{{ $url }}" class="mt-2 grid max-w-xl grid-cols-2 items-end gap-3 sm:grid-cols-3">
            <input type="hidden" name="period" value="custom">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <x-form.date name="from" :label="__('reports.from')" :value="$period?->from->toDateString() ?? ''" :max="$today" /><x-form.date name="to" :label="__('reports.to')" :value="$period?->to->toDateString() ?? $today" :max="$today" />
            <button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('reports.presets.custom') }}</button>
        </form>
    </details>
    @if ($period?->error)<p class="text-red-700" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    <p class="text-gray-600">{{ $period?->label() ?? __('livestock_books.whole') }}</p>
</div>
