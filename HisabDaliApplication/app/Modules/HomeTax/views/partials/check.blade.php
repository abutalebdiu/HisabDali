{{-- M52.06 What the papers say and what there is, side by side. Needs $f. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; $c = $f['check']; @endphp
<dl class="divide-y divide-gray-100 text-sm">
    @foreach (['last', 'sources', 'lived', 'out', 'papers', 'there'] as $key)
        @continue($c[$key] === null || ($key === 'out' && $c[$key] === 0))
        <div @class(['flex justify-between gap-3 py-2', 'font-semibold' => in_array($key, ['papers', 'there'], true)])><dt>{{ __('home_tax.check.'.$key) }}</dt><dd class="shrink-0 tabular-nums">{{ Money::signed(in_array($key, ['lived', 'out'], true) ? -$c[$key] : $c[$key]) }}</dd></div>
    @endforeach
</dl>
<p class="mt-2 text-sm font-medium">
    @if ($c['difference'] === null){{ __('home_tax.check_need') }}@elseif ($c['difference'] === 0){{ __('home_tax.check_ok') }}@else{{ __($c['difference'] > 0 ? 'home_tax.check_more' : 'home_tax.check_less', ['amount' => Money::show($c['difference'])]) }}@endif
</p>
@if ($f['began'] !== 0)<p class="mt-1 text-sm text-gray-600">{{ __('home_tax.began', ['amount' => Money::signed($f['began'])]) }}</p>@endif
