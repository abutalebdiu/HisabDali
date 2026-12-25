{{-- M55.01 Many units of a house at once: floors and units on a floor, then the numbers to look over. Needs $ask, $rows, $error, $houses, $may. Added by hand after M50 (batch 33). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('rent_houses.nav.many')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_houses.nav.many') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('rent_units.many.help') }}</p>
    @include('properties::partials.nav', ['at' => 'many'])
    <form method="GET" action="{{ route('panel.rent_units.many') }}" class="card max-w-3xl space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="ask_house">{{ __('rent_units.fields.house_id') }}</label><select id="ask_house" name="house" class="input">@foreach ($houses as $id => $name)<option value="{{ $id }}" @selected($ask['house'] === (string) $id)>{{ $name }}</option>@endforeach</select></div>
            <div><label class="label" for="ask_kind">{{ __('rent_units.fields.kind') }}</label><select id="ask_kind" name="kind" class="input">@foreach (__('rent_units.options.kind') as $key => $name)<option value="{{ $key }}" @selected($ask['kind'] === $key)>{{ $name }}</option>@endforeach</select></div>
        </div>
        <div class="grid gap-4 sm:grid-cols-4">
            @foreach (['floor_from' => 1, 'floor_to' => null, 'per_floor' => null, 'sq_ft' => null] as $f => $start)<div><label class="label" for="{{ $f }}">{{ __('rent_units.fields.'.$f) }}</label><input id="{{ $f }}" name="{{ $f }}" value="{{ Display::number($ask[$f] ?? $start) }}" inputmode="numeric" autocomplete="off" class="input" @required($f !== 'sq_ft')></div>@endforeach
        </div>
        <p class="help">{{ __('rent_units.form.floor') }}</p>
        <fieldset><legend class="label">{{ __('rent_units.fields.pattern') }}</legend><div class="grid gap-2 sm:grid-cols-2">@foreach (__('flats.options.pattern') as $key => $name)<label class="flex items-center gap-2 text-sm"><input type="radio" name="pattern" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($ask['pattern'] === $key)> {{ $name }}</label>@endforeach</div></fieldset>
        <button type="submit" @class(['btn-primary' => $rows === [], 'btn-secondary' => $rows !== []])>{{ __('rent_units.many.show') }}</button>
    </form>
    @if ($error)<p class="alert-error mt-3 max-w-3xl" role="alert">{{ $error }}</p>@endif
    @foreach (['rows', 'number'] as $f)@error($f)<p class="alert-error mt-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($rows !== [])
        <form method="POST" action="{{ route('panel.rent_units.many.store') }}" class="card mt-4 max-w-3xl" novalidate>@csrf <input type="hidden" name="house_id" value="{{ $ask['house'] }}"><input type="hidden" name="kind" value="{{ $ask['kind'] }}">
            <h2 class="font-semibold">{{ __('rent_units.many.look', ['house' => $houses[$ask['house']]]) }}</h2><p class="help mb-3">{{ __('rent_units.many.look_help') }}</p>
            <ul class="divide-y divide-gray-100">
                @foreach ($rows as $i => $r)
                    <li class="flex flex-wrap items-center gap-3 py-2"><input type="hidden" name="rows[{{ $i }}][floor]" value="{{ $r['floor'] }}">
                        <span class="w-20 shrink-0 text-sm text-gray-600">{{ $r['floor'] === 0 ? __('rent_units.ground') : __('rent_units.floor_n', ['n' => Display::number($r['floor'])]) }}</span>
                        <input name="rows[{{ $i }}][number]" value="{{ old("rows.$i.number", $r['number']) }}" maxlength="20" class="input w-28" aria-label="{{ __('rent_units.fields.number') }}">
                        <input name="rows[{{ $i }}][sq_ft]" value="{{ old("rows.$i.sq_ft", Display::number($ask['sq_ft'])) }}" inputmode="numeric" class="input w-28 text-right" aria-label="{{ __('rent_units.fields.sq_ft') }}" placeholder="{{ __('rent_units.fields.sq_ft') }}">
                        @if ($r['there'])<span class="text-xs text-amber-800">{{ __('rent_units.many.there') }}</span>@endif
                        @foreach (['number', 'sq_ft'] as $f)@error("rows.$i.$f")<p class="error w-full" role="alert">{{ $message }}</p>@enderror @endforeach</li>
                @endforeach
            </ul>
            <button type="submit" class="btn-primary mt-4">{{ __('rent_units.many.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
