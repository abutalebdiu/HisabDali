{{-- M29.01 Tell a price, step 2: where and how much. Needs $subject, $groups (words of the area => markets), $market, $today, $back, $left, $on, $formKey. Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Models\MarketPrice; use App\Modules\MarketPrices\Support\PriceUnits; use App\Support\Display;
    $units = $subject->units(); $unit = old('unit', $subject->unit); $kind = old('kind', 'wholesale'); $grades = $subject->gradeWords();
@endphp
<x-layouts.panel :title="__('market_prices.tell.title')">
    <a href="{{ route('panel.price_reports.create') }}" class="btn-link !px-0">← {{ __('market_prices.tell.other') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('market_prices.tell.of', ['name' => $subject->label()]) }}</h1>
    @if (! $on || $left === 0)
        <p class="card text-gray-700">{{ __($on ? 'market_prices.tell.none_left' : 'market_prices.errors.reports_off') }}</p>
    @elseif ($groups === [])
        <p class="card text-gray-700">{{ __('market_prices.tell.no_markets') }} <a href="{{ route('panel.price_reports.market') }}" class="btn-link">{{ __('market_prices.tell.market_missing') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.price_reports.store') }}" class="card max-w-xl space-y-5" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="subject" value="{{ $subject->getKey() }}">
            @error('subject')<p class="error">{{ $message }}</p>@enderror
            <div>
                <label for="market" class="label">{{ __('market_prices.tell.where') }}</label>
                <select id="market" name="market" @class(['input', 'input-error' => $errors->has('market')]) required>
                    <option value="">{{ __('ui.select_one') }}</option>
                    @foreach ($groups as $area => $list)<optgroup label="{{ $area }}">@foreach ($list as $id => $name)<option value="{{ $id }}" @selected(old('market', $market) === $id)>{{ $name }}</option>@endforeach</optgroup>@endforeach
                </select>
                @error('market')<p class="error">{{ $message }}</p>@enderror
                <p class="help"><a href="{{ route('panel.price_reports.market') }}" class="btn-link !px-0">{{ __('market_prices.tell.market_missing') }}</a></p>
            </div>
            <fieldset>
                <legend class="label">{{ __('market_prices.tell.which_unit') }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($units as $u)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="unit" value="{{ $u }}" @checked($unit === $u) class="size-4"> {{ PriceUnits::label($u) }}</label>@endforeach</div>
                @error('unit')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="low" :label="__('market_prices.tell.low')" required />
                <x-form.number name="high" :label="__('market_prices.tell.high')" />
                <p class="help col-span-2 !mt-0">{{ __('market_prices.tell.high_help') }}</p>
            </div>
            <fieldset>
                <legend class="label">{{ __('market_prices.fields.kind') }}</legend>
                <div class="grid gap-2">@foreach (MarketPrice::KINDS as $k)<label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k) class="mt-1 size-4"> <span>{{ __('market_prices.kinds.'.$k) }}<span class="block text-xs text-gray-500">{{ __('market_prices.kind_help.'.$k) }}</span></span></label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div><label for="day" class="label">{{ __('market_prices.tell.when') }}</label><input type="date" id="day" name="day" value="{{ old('day', $today) }}" max="{{ $today }}" @class(['input', 'input-error' => $errors->has('day')])><p class="help">{{ __('market_prices.tell.when_help', ['days' => Display::number($back)]) }}</p>@error('day')<p class="error">{{ $message }}</p>@enderror</div>
            @if (count($grades) > 1)
                <x-form.select name="grade" :label="__('market_prices.fields.grade')" :value="$grades[0]" :options="array_combine($grades, $grades)" />
            @endif
            <x-form.text name="note" :label="__('market_prices.tell.note')" maxlength="300" :help="__('market_prices.tell.note_help')" />
            <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('market_prices.tell.name_hidden') }} {{ __('market_prices.tell.left', ['count' => Display::number($left)]) }}</p>
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base">{{ __('market_prices.tell.send') }}</button>
        </form>
    @endif
</x-layouts.panel>
