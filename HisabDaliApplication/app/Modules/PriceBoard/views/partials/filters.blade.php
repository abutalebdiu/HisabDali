{{-- M29.02 The unit of things sold by weight, and prices of another district. Needs $place, $weight, $here (address of the page), $extra (what stays in it), $units (show the choice of the unit), $reach (other districts can be looked at). Added by hand (batch 25). --}}
@php use App\Modules\MarketPrices\Support\PriceUnits; use App\Modules\PriceBoard\Support\Board; use App\Support\Site\Locations;
    $stay = $extra + array_filter(['district' => $place->own ? null : $place->district]);
    $go = fn (array $q) => $here.(($q = array_filter($q)) === [] ? '' : '?'.http_build_query($q)); @endphp
@if ($units)
    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" role="group" aria-label="{{ __('price_board.unit') }}">
        <span class="text-gray-600">{{ __('price_board.unit') }}:</span>
        @foreach ([null, ...Board::WEIGHTS] as $w)
            <a href="{{ $go($stay + ['unit' => $w]) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $weight === $w, 'border-gray-200 bg-white text-gray-700' => $weight !== $w]) @if ($weight === $w) aria-current="true" @endif>{{ $w === null ? __('price_board.unit_usual') : PriceUnits::label($w, true) }}</a>
        @endforeach
    </div>
@endif
@if ($reach)
    <details class="mb-4 text-sm" @if (! $place->own) open @endif>
        <summary class="cursor-pointer py-1 text-emerald-700">{{ __('price_board.look_elsewhere') }}</summary>
        <form method="GET" action="{{ $here }}" class="mt-2 flex max-w-md flex-wrap gap-2">
            @foreach (array_filter($extra + ['unit' => $weight]) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <label for="district" class="sr-only">{{ __('price_board.site.district') }}</label>
            <select id="district" name="district" class="input min-w-0 flex-1">
                @foreach (Locations::grouped() as $division => $list)<optgroup label="{{ $division }}">@foreach ($list as $key => $name)<option value="{{ $key }}" @selected($place->district === $key)>{{ $name }}</option>@endforeach</optgroup>@endforeach
            </select>
            <button type="submit" class="btn-secondary">{{ __('price_board.look') }}</button>
        </form>
        @if (! $place->own)<a href="{{ $go($extra + ['unit' => $weight]) }}" class="mt-2 inline-block text-emerald-700 hover:underline">{{ __('price_board.back_own') }}</a>@endif
    </details>
@endif
