{{-- M66.04 A look before the return is written: from which purchase, for how much, off what. Needs $party, $offer, $data, $shares, $value, $late, $over, $owed, $accounts, $cash. Written by hand (batch 40). --}}
@php use App\Modules\BookSeasons\Support\ReturnOffer; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Display; use Carbon\CarbonImmutable; $date = fn (string $d) => Display::date(CarbonImmutable::parse($d)); @endphp
<x-layouts.panel :title="__('publisher_returns.new')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('publisher_returns.to', ['name' => $party->name]) }}</h1>
    <form method="POST" action="{{ route('panel.publisher_returns.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf
        @foreach (['supplier' => $party->id, 'form_key' => $data['form_key'], 'returned_on' => $data['returned_on'], 'note' => $data['note']] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @foreach ($data['qty'] as $id => $n)<input type="hidden" name="qty[{{ $id }}]" value="{{ Num::format($n, 3) }}">@endforeach
        <p class="text-sm text-gray-600">{{ __('publisher_returns.shared') }}</p>
        @foreach ($shares as $parts)
            <section class="card"><h2 class="font-semibold">{{ __('publisher_returns.from', ['number' => $parts[0]['number'], 'day' => $date($parts[0]['day'])]) }}@if ($parts[0]['late']) <span class="text-sm font-normal text-amber-800">{{ __('publisher_returns.over_since', ['day' => $date($parts[0]['last_day'])]) }}</span>@endif</h2>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($parts as $part)@php $item = $offer->goods[(string) $part['line']->item_id]['item']; @endphp<li class="flex justify-between gap-3 py-2"><span>{{ $item->name }}</span><span class="shrink-0 text-right">{{ ReturnOffer::text($part['qty'], $item) }}<span class="block text-xs text-gray-600">{{ Money::show($part['value']) }}</span></span></li>@endforeach</ul></section>
        @endforeach
        <section class="card space-y-3">
            <p class="text-lg font-semibold">{{ __('publisher_returns.worth', ['sum' => Money::show($value)]) }}</p>
            <p class="text-sm">{{ __('publisher_returns.owed', ['sum' => Money::show($owed)]) }}</p>
            @if ($value <= $owed)<p class="text-sm">{{ __('publisher_returns.off') }}</p><input type="hidden" name="rest" value="keep">@else
                <fieldset><legend class="font-medium">{{ __('publisher_returns.rest', ['sum' => Money::show($value - $owed)]) }}</legend>
                    <label class="mt-2 flex items-center gap-2"><input type="radio" name="rest" value="keep" checked class="h-5 w-5 text-emerald-600"> {{ __('publisher_returns.rest_keep') }}</label>
                    <label class="mt-2 flex items-center gap-2"><input type="radio" name="rest" value="money" class="h-5 w-5 text-emerald-600"> {{ __('publisher_returns.rest_money') }}</label>
                    <div class="mt-2 max-w-xs"><x-form.select name="account_id" :label="__('publisher_returns.fields.account_id')" :value="$cash" :options="$accounts" /></div></fieldset>
            @endif
            @if ($late)<label class="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><input type="checkbox" name="late_ok" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('publisher_returns.late_ok') }}</label>@endif
            @if ($over)<label class="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><input type="checkbox" name="over_ok" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('publisher_returns.over_ok', ['pct' => Display::quantity($offer->terms->most_percent_bp / 100), 'most' => Money::show($offer->limit['most']), 'returned' => Money::show($offer->limit['returned'])]) }}</label>@endif
        </section>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('publisher_returns.save') }}</button><a href="{{ route('panel.publisher_returns.create', ['supplier' => $party->id]) }}" class="btn-secondary">{{ __('publisher_returns.back') }}</a></div>
    </form>
</x-layouts.panel>
