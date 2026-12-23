{{-- M40.03 Owners and shares of one bus, from a day on (/panel/bus_owners/bus/{asset}). Needs $asset, $now, $all, $last, $from, $parties, $rows. Added by hand (batch 26). --}}
@php
    use App\Modules\CityBus\Support\Owners; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Carbon\CarbonImmutable;
    $mine = old('form') === 'terms'; $others = $now ? $now->owners->whereNotNull('party_id')->values() : collect(); $w = fn (string $k) => __('bus_shares.fields.'.$k);
@endphp
<x-layouts.panel :title="__('bus_shares.set_terms')">
    <a href="{{ route('panel.bus_owners.index') }}" class="btn-link !px-0">← {{ __('bus_shares.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bus_shares.terms_title', ['bus' => Vehicles::label($asset)]) }}</h1>
    @if ($errors->has('terms'))<p class="error mb-3" role="alert">{{ $errors->first('terms') }}</p>@endif
    @if ($all->isNotEmpty())
        <ul class="mb-4 grid gap-3 sm:grid-cols-2">
            @foreach ($all as $t)
                <li class="card !p-4"><p class="mb-1 text-sm font-medium">{{ __('bus_shares.since', ['day' => Display::date($t->from_on)]) }}</p>@include('city_bus::owners._shares', ['terms' => $t])
                    @if ($last === null || $t->from_on->toDateString() > $last)<form method="POST" action="{{ route('panel.bus_owners.terms.destroy', $t) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm text-red-700">{{ __('bus_shares.drop_terms') }}</button></form>@endif</li>
            @endforeach
        </ul>
    @endif
    <form method="POST" action="{{ route('panel.bus_owners.terms.save', $asset) }}" class="card space-y-4" novalidate>
        @csrf<input type="hidden" name="form" value="terms">
        <div><h2 class="font-semibold">{{ __('bus_shares.new_terms') }}</h2><p class="help">{{ __('bus_shares.help.terms') }}</p>@if ($last)<p class="help">{{ __('bus_shares.help.locked', ['day' => Display::date(CarbonImmutable::parse($last))]) }}</p>@endif</div>
        <div class="max-w-xs">@include('city_bus::partials.box', ['form' => 'terms', 'type' => 'date', 'name' => 'from_on', 'label' => $w('from_on'), 'value' => $from, 'needed' => true, 'help' => null])</div>
        @if ($mine && $errors->has('owners'))<p class="error" role="alert">{{ $errors->first('owners') }}</p>@endif
        <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200">
            @for ($i = 0; $i < $rows; $i++)
                @php $o = $others->get($i); $at = 'owners.'.$i.'.'; $wrong = collect(['party_id', 'name', 'mobile', 'percent'])->map(fn ($f) => $mine ? $errors->first($at.$f) : '')->filter()->first(); $party = $mine ? old($at.'party_id') : $o?->party_id; @endphp
                <li class="grid grid-cols-[1fr_6rem] gap-2 px-3 py-3 sm:grid-cols-[1fr_1fr_10rem_6rem]">
                    <select name="owners[{{ $i }}][party_id]" class="input" aria-label="{{ __('bus_shares.pick_party') }} {{ Display::number($i + 1) }}"><option value="">{{ __('bus_shares.pick_party') }}</option>@foreach ($parties as $id => $name)<option value="{{ $id }}" @selected((string) $party === (string) $id)>{{ $name }}</option>@endforeach</select>
                    <input type="text" name="owners[{{ $i }}][percent]" value="{{ Display::number($mine ? old($at.'percent') : ($o ? Money::toTaka($o->percent_bp) : '')) }}" inputmode="decimal" autocomplete="off" placeholder="{{ $w('percent') }}" aria-label="{{ $w('percent') }} {{ Display::number($i + 1) }}" class="input text-right sm:order-last">
                    <input type="text" name="owners[{{ $i }}][name]" value="{{ $mine ? old($at.'name') : '' }}" maxlength="100" placeholder="{{ __('bus_shares.new_name') }}" aria-label="{{ __('bus_shares.new_name') }} {{ Display::number($i + 1) }}" class="input col-span-2 sm:col-span-1">
                    <input type="text" name="owners[{{ $i }}][mobile]" value="{{ $mine ? old($at.'mobile') : '' }}" maxlength="20" inputmode="tel" placeholder="{{ $w('mobile') }}" aria-label="{{ $w('mobile') }} {{ Display::number($i + 1) }}" class="input col-span-2 sm:col-span-1">
                    @if ($wrong)<p class="error col-span-2 sm:col-span-4 sm:order-last">{{ $wrong }}</p>@endif
                </li>
            @endfor
        </ul>
        <div class="grid gap-3 sm:grid-cols-3">
            @include('city_bus::partials.box', ['form' => 'terms', 'type' => 'select', 'name' => 'fee_kind', 'label' => $w('fee_kind'), 'options' => __('bus_shares.fee'), 'empty' => false, 'value' => $now?->fee_kind ?? 'none', 'needed' => true, 'help' => __('bus_shares.help.fee')])
            @include('city_bus::partials.box', ['form' => 'terms', 'type' => 'number', 'name' => 'fee_day', 'label' => $w('fee_day'), 'value' => $now?->fee_kind === 'day' ? Money::toTaka($now->fee_paisa) : null, 'needed' => false, 'help' => null])
            @include('city_bus::partials.box', ['form' => 'terms', 'type' => 'number', 'name' => 'fee_percent', 'label' => $w('fee_percent'), 'value' => $now?->fee_kind === 'percent' ? Money::toTaka($now->fee_bp) : null, 'needed' => false, 'help' => null])
        </div>
        @include('city_bus::partials.box', ['form' => 'terms', 'type' => 'text', 'name' => 'terms_note', 'label' => $w('terms_note'), 'value' => null, 'needed' => false, 'help' => null])
        <p class="help">{{ __('bus_shares.help.method') }}</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
