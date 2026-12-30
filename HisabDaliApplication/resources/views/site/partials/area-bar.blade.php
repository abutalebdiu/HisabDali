{{--
    "ডেলিভারি যাবে: জেলা, উপজেলা" (M16.06): the bar on top of the shop and of the shop's search results. The
    choice is remembered (BuyerArea); "সব জেলা" shows the whole country. The upazilas are those of the district
    in use, so after another district is chosen its own come with the next page; so do the unions of an upazila (batch 50).
    Added by hand (batch 13).
--}}
@php
    use App\Modules\Storefront\Support\BuyerArea;
    use App\Support\Site\Unions;
    use App\Support\Site\Upazilas;
    $area = BuyerArea::district();
    $hint = BuyerArea::isFromAccount() ? __('location.from_profile') : ($area !== null ? __('storefront.area.shown', ['place' => BuyerArea::label()]) : __('site.shop.location_hint'));
    $box = 'h-9 min-w-0 rounded-lg border border-emerald-200 bg-white px-2 text-sm text-gray-900';
@endphp
<div class="border-t border-emerald-100 bg-emerald-50">
    <form method="POST" action="{{ route('shop.location') }}" class="mx-auto flex max-w-6xl flex-wrap items-center gap-2 px-4 py-2 text-sm">
        @csrf
        <label for="buyer_district" class="flex w-full items-center font-medium text-emerald-800 sm:w-auto">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-1 h-4 w-4']){{ __('site.shop.location_label') }}:</label>
        @include('site.partials.location-select', ['id' => 'buyer_district', 'selected' => $area, 'placeholder' => __('storefront.area.all'), 'class' => $box.' flex-1 sm:w-44 sm:flex-none'])
        @if ($area !== null)
            <select id="buyer_upazila" name="upazila" aria-label="{{ __('location.upazila') }}" class="{{ $box }} flex-1 sm:w-44 sm:flex-none">
                <option value="">{{ __('storefront.area.any_upazila') }}</option>
                @foreach (Upazilas::of($area) as [$bn])
                    <option value="{{ $bn }}" @selected(BuyerArea::upazila() === $bn)>{{ Upazilas::label($area, $bn) }}</option>
                @endforeach
            </select>
            <script>document.getElementById('buyer_district').addEventListener('change', (e) => { const u = document.getElementById('buyer_upazila'); u.value = ''; u.hidden = e.target.value !== @js($area); });</script>
        @endif
        @if (($areaUpazila = BuyerArea::upazila()) !== null && Unions::of($area, $areaUpazila) !== [])
            <input type="hidden" name="union_of" value="{{ $areaUpazila }}">
            <select id="buyer_union" name="union" aria-label="{{ __('storefront.union.label') }}" class="{{ $box }} flex-1 sm:w-44 sm:flex-none">
                <option value="">{{ __('storefront.union.any') }}</option>
                @foreach (Unions::names($area, $areaUpazila) as $bn)
                    <option value="{{ $bn }}" @selected(BuyerArea::union() === $bn)>{{ Unions::label($area, $areaUpazila, $bn) }}</option>
                @endforeach
            </select>
            <script>for (const id of ['buyer_district', 'buyer_upazila']) document.getElementById(id).addEventListener('change', () => { const u = document.getElementById('buyer_union'); u.value = ''; u.hidden = true; });</script>
        @endif
        <button type="submit" class="h-9 w-auto shrink-0 whitespace-nowrap rounded-lg bg-emerald-600 px-3 text-sm font-medium text-white hover:bg-emerald-700">{{ __('site.shop.location_save') }}</button>
        <span class="hidden min-w-0 flex-1 truncate text-xs text-emerald-800 lg:block">{{ $hint }}</span>
    </form>
</div>
