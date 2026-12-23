{{-- M29.02 District and unit on the public pages. Needs $here, $extra, $district, $weight. Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\Board; use App\Support\Site\Locations; @endphp
<form method="GET" action="{{ $here }}" class="mt-4 flex max-w-xl flex-wrap items-end gap-2">
    @foreach ($extra as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    <div class="min-w-40 flex-1"><label for="district" class="label">{{ __('price_board.site.district') }}</label>
        <select id="district" name="district" class="input">
            <option value="all">{{ __('price_board.whole_country') }}</option>
            @foreach (Locations::grouped() as $division => $list)<optgroup label="{{ $division }}">@foreach ($list as $key => $name)<option value="{{ $key }}" @selected($district === $key)>{{ $name }}</option>@endforeach</optgroup>@endforeach
        </select></div>
    <div><label for="unit" class="label">{{ __('price_board.unit') }}</label>
        <select id="unit" name="unit" class="input"><option value="">{{ __('price_board.unit_usual') }}</option>@foreach (Board::WEIGHTS as $w)<option value="{{ $w }}" @selected($weight === $w)>{{ PriceUnits::label($w, true) }}</option>@endforeach</select></div>
    <button type="submit" class="btn-primary">{{ __('price_board.look') }}</button>
</form>
