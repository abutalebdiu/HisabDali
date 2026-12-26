{{-- M61.02 Sacks come in: one small form. Needs $seasons, $season, $party, $parties, $mayParty, $mayRent, $rooms, $goods, $varieties, $rates, $today, $formKey. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_lots.new')">
    <a href="{{ route('panel.cold_lots.index') }}" class="btn-link !px-0">← {{ __('cold_lots.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('cold_lots.new') }}</h1>
    <form method="POST" action="{{ route('panel.cold_lots.store') }}" class="card grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <x-form.select name="party_id" :label="__($mayParty ? 'cold_lots.fields.party_id' : 'cold_lots.fields.party_only')" :options="['' => __('cold_lots.choose')] + $parties" :value="$party" />
        @if ($mayParty)<x-form.text name="party_name" :label="__('cold_lots.fields.party_name')" maxlength="100" :help="__('cold_lots.help.party_name')" />@endif
        <x-form.text name="goods" :label="__('cold_lots.fields.goods')" :value="$goods->first() ?? __('cold_lots.potato')" list="cold_goods" maxlength="80" required />
        <x-form.text name="variety" :label="__('cold_lots.fields.variety')" list="cold_varieties" maxlength="80" />
        <datalist id="cold_goods">@foreach ($goods as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
        <datalist id="cold_varieties">@foreach ($varieties as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
        <x-form.number name="sacks" :label="__('cold_lots.fields.sacks')" :decimals="0" class="text-lg" required />
        <x-form.number name="sack_kilos" :label="__('cold_lots.fields.sack_kilos')" :decimals="3" />
        <x-form.number name="kilos" :label="__('cold_lots.fields.kilos')" :decimals="3" :help="__('cold_lots.help.kilos')" />
        <x-form.date name="in_on" :label="__('cold_lots.fields.in_on')" :value="$today" :max="$today" required />
        <x-form.select name="room_id" :label="__('cold_lots.fields.room_id')" :options="$rooms" required />
        <x-form.text name="place" :label="__('cold_lots.fields.place')" maxlength="120" />
        @if ($errors->has('over') || old('over'))<div class="sm:col-span-2"><x-form.checkbox name="over" :label="__('cold_lots.fields.over')" /></div>@endif
        <x-form.text name="mark" :label="__('cold_lots.fields.mark')" maxlength="120" />
        @if ($seasons->count() > 1)<x-form.select name="season_id" :label="__('cold_seasons.singular')" :options="$seasons->pluck('name', 'id')->all()" :value="$season->getKey()" required />@else<input type="hidden" name="season_id" value="{{ $season->getKey() }}">@endif
        @if ($mayRent)<x-form.number name="rent" :label="__('cold_lots.fields.rent')" :help="__('cold_lots.help.rent')" />@endif
        <x-form.text name="note" :label="__('cold_lots.fields.note')" maxlength="300" />
        <div class="text-sm text-gray-600 sm:col-span-2">
            @if ($rates->isEmpty())<p class="text-amber-900">{{ __('cold_lots.no_rates') }}</p>@else<p>{{ __('cold_lots.rates_now') }} @foreach ($rates as $rate){{ $loop->first ? '' : ', ' }}{{ $rate->goods }}@if ($rate->sack_kilos) {{ __('cold_seasons.of_kilos', ['n' => Display::number($rate->sack_kilos)]) }}@endif {{ Money::show($rate->rent_paisa) }}@endforeach</p>@endif
        </div>
        <div class="flex gap-2 sm:col-span-2"><button type="submit" class="btn-primary !py-3">{{ __('cold_lots.save_in') }}</button><a href="{{ route('panel.cold_lots.index') }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
