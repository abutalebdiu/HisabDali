{{-- M29.01 The quick sheet of a market and a day. Needs $markets, $market, $day, $kind, $subjects, $now, $before. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MarketPrices\Support\PriceUnits; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.market_price.update');
    // As typed: whole taka without ".00".
    $typed = fn (?int $paisa) => $paisa === null ? '' : Display::number(preg_replace('/\.00$/', '', Money::toTaka($paisa)));
@endphp
<x-layouts.admin :title="__('market_prices.sheet.title')">
    @include('market_prices::partials.nav', ['active' => 'sheet'])
    <h1 class="text-xl font-semibold">{{ __('market_prices.sheet.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('market_prices.sheet.text') }}</p>
    @if ($markets->isEmpty())
        <p class="card text-gray-600">{{ __('market_prices.missing.no_markets') }} @allowed('admin.market_price.update')<a href="{{ route('admin.price_markets.create') }}" class="btn-link">{{ __('ui.add_new', ['item' => __('price_markets.singular')]) }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('admin.market_prices.sheet') }}" class="card mb-4 grid gap-3 sm:grid-cols-4 sm:items-end">
            <div><label for="sheet_market" class="label">{{ __('market_prices.fields.market') }}</label>
                <select id="sheet_market" name="market" class="input" required><option value="">{{ __('ui.select_one') }}</option>@foreach ($markets as $m)<option value="{{ $m->getKey() }}" @selected($market?->getKey() === $m->getKey())>{{ $m->label() }}, {{ $m->upazila?->label() }}</option>@endforeach</select></div>
            <div><label for="sheet_day" class="label">{{ __('market_prices.fields.day') }}</label><input type="date" id="sheet_day" name="day" value="{{ $day }}" max="{{ \App\Modules\MarketPrices\Support\PriceBook::today() }}" class="input"></div>
            <div><label for="sheet_kind" class="label">{{ __('market_prices.fields.kind') }}</label><select id="sheet_kind" name="kind" class="input">@foreach (__('market_prices.kinds') as $key => $word)<option value="{{ $key }}" @selected($kind === $key)>{{ $word }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('market_prices.sheet.open') }}</button>
        </form>
    @endif

    @if ($market && $subjects->isEmpty())
        <p class="card text-gray-600">{{ __('market_prices.sheet.no_subjects') }}</p>
    @elseif ($market)
        @unless ($market->sitsOn($day))<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('market_prices.sheet.not_sitting', ['days' => $market->daysLabel()]) }}</p>@endunless
        <form method="POST" action="{{ route('admin.market_prices.sheet.save') }}" novalidate>
            @csrf
            <input type="hidden" name="market" value="{{ $market->getKey() }}"><input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="kind" value="{{ $kind }}">
            <h2 class="mb-2 font-semibold">{{ $market->label() }}, {{ $market->placeLabel() }}</h2>
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('market_prices.fields.subject') }}</th><th>{{ __('market_prices.sheet.before') }}</th><th>{{ __('market_prices.fields.low') }}</th><th>{{ __('market_prices.fields.high') }}</th></tr></thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            @php
                                $id = $subject->getKey(); $row = $now[$id] ?? null; $old = $before[$id] ?? null;
                                // In the unit of the sheet, whatever it was told in.
                                $of = fn (string $end) => $row === null ? null : PriceUnits::toPaisa($row->{$end.'_milli'}, $subject->unit);
                            @endphp
                            <tr>
                                <td><span class="font-medium">{{ $subject->label() }}</span><span class="block text-xs text-gray-500">{{ __('market_prices.per', ['unit' => PriceUnits::label($subject->unit)]) }}</span></td>
                                <td class="whitespace-nowrap text-sm text-gray-600">@if ($old){{ PriceUnits::money($old->low_milli, $subject->unit) }}@if ($old->high_milli !== $old->low_milli) – {{ PriceUnits::money($old->high_milli, $subject->unit) }}@endif<span class="block text-xs">{{ Display::date($old->day) }}</span>@endif</td>
                                @foreach (['low', 'high'] as $end)
                                    <td class="min-w-28">
                                        <input type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $id }}][{{ $end }}]" value="{{ old('rows.'.$id.'.'.$end, $end === 'high' && $row && $row->high_milli === $row->low_milli ? '' : $typed($of($end))) }}" aria-label="{{ $subject->label() }}, {{ __('market_prices.fields.'.$end) }}" @disabled(! $may) @class(['input', 'input-error' => $errors->has('rows.'.$id.'.'.$end)])>
                                        @error('rows.'.$id.'.'.$end)<p class="error">{{ $message }}</p>@enderror
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('far_ok')<div class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2"><input type="checkbox" name="far_ok" value="1" class="size-4"> {{ __('market_prices.sheet.far_ok') }}</label></div>@enderror
            @if ($may)<button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>@endif
        </form>
    @endif
</x-layouts.admin>
