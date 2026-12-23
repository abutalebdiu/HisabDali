{{-- M33.05 The table of the oldest period that waits, before it is written. Needs $period, $rows, $total, $waiting. Added by hand (batch 25). --}}
@php
    use App\Modules\Depreciation\Support\Books; use App\Modules\Depreciation\Support\Runs; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; use Illuminate\Support\Str;
    $label = Runs::label($period['kind'], $period['starts_on'], $period['ends_on']);
@endphp
<x-layouts.panel :title="__('depreciation.runs.title', ['period' => $label])">
    <a href="{{ route('panel.depreciation.runs.index') }}" class="btn-link !px-0">← {{ __('depreciation.nav.runs') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.runs.title', ['period' => $label]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('depreciation.runs.preview', ['date' => Display::date(CarbonImmutable::parse($period['ends_on']))]) }}</p>
    @include('depreciation::partials.stuck')
    <div class="card overflow-x-auto p-0 text-sm"><table class="w-full">
        <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach (['asset', 'before', 'amount', 'after'] as $c)<th @class(['px-3 py-2 font-medium', 'text-right' => $c !== 'asset'])>{{ __('depreciation.runs.columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-3 py-2">{{ $r['book']->asset->label() }}<span class="block text-xs text-gray-500">{{ Books::rule($r['book']->term()) }}@if ($r['from'] !== $period['starts_on']), {{ __('depreciation.show.from', ['date' => Display::date(CarbonImmutable::parse($r['from']))]) }}@endif</span></td><td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::show($r['cost'] - $r['lost']) }}</td><td class="whitespace-nowrap px-3 py-2 text-right font-semibold">{{ Money::show($r['amount']) }}</td><td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::show($r['cost'] - $r['lost'] - $r['amount']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr class="border-t border-gray-300 font-semibold"><td class="px-3 py-2" colspan="2">{{ __('depreciation.register.total') }}</td><td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::show($total) }}</td><td></td></tr></tfoot>
    </table></div>
    @if (count($rows) < count($period['rows']))<p class="mt-2 text-xs text-gray-500">{{ __('depreciation.runs.in_parts', ['count' => Display::number(count($rows))]) }}</p>@endif
    <p class="mt-2 text-xs text-gray-500">{{ __('depreciation.days_rule') }} {{ __('depreciation.runs.no_money') }}</p>
    <form method="POST" action="{{ route('panel.depreciation.runs.store') }}" class="mt-3">@csrf
        <input type="hidden" name="form_key" value="{{ Str::uuid() }}"><input type="hidden" name="ends_on" value="{{ $period['ends_on'] }}"><input type="hidden" name="seen" value="{{ $total }}">
        @error('run')<p class="error mb-2">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary">{{ __('depreciation.runs.write') }}</button>
    </form>
</x-layouts.panel>
