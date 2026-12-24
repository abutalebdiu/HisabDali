{{-- M50.01 Many flats at once: floors and flats on a floor, then the numbers to look over. Needs $ask, $rows, $error. Added by hand (batch 31). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('flats.many.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flats.many.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flats.many.help') }}</p>
    @include('flats::partials.nav', ['at' => 'many'])
    <form method="GET" action="{{ route('panel.flats.many') }}" class="card max-w-3xl space-y-4">
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach (['floor_from' => 1, 'floor_to' => null, 'per_floor' => null] as $f => $start)<div><label class="label" for="{{ $f }}">{{ __('flats.fields.'.$f) }}</label><input id="{{ $f }}" name="{{ $f }}" value="{{ Display::number($ask[$f] ?? $start) }}" inputmode="numeric" autocomplete="off" class="input" required>@if ($f === 'floor_from')<p class="help">{{ __('flats.form.floor') }}</p>@endif</div>@endforeach
        </div>
        <fieldset><legend class="label">{{ __('flats.fields.pattern') }}</legend><div class="grid gap-2 sm:grid-cols-2">@foreach (__('flats.options.pattern') as $key => $name)<label class="flex items-center gap-2 text-sm"><input type="radio" name="pattern" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($ask['pattern'] === $key)> {{ $name }}</label>@endforeach</div></fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="ask_sq_ft">{{ __('flats.fields.sq_ft') }}</label><input id="ask_sq_ft" name="sq_ft" value="{{ Display::number($ask['sq_ft']) }}" inputmode="numeric" autocomplete="off" class="input"></div>
            <div><label class="label" for="ask_block">{{ __('flats.fields.block') }}</label><input id="ask_block" name="block" value="{{ $ask['block'] }}" maxlength="40" class="input"><p class="help">{{ __('flats.form.block') }}</p></div>
        </div>
        <button type="submit" @class(['btn-primary' => $rows === [], 'btn-secondary' => $rows !== []])>{{ __('flats.many.show') }}</button>
    </form>
    @if ($error)<p class="alert-error mt-3 max-w-3xl" role="alert">{{ $error }}</p>@endif
    @error('rows')<p class="alert-error mt-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($rows !== [])
        <form method="POST" action="{{ route('panel.flats.many.store') }}" class="card mt-4 max-w-3xl" novalidate>@csrf <input type="hidden" name="block" value="{{ $ask['block'] }}">
            <h2 class="font-semibold">{{ __('flats.many.look') }}</h2><p class="help mb-3">{{ __('flats.many.look_help') }}</p>
            <ul class="divide-y divide-gray-100">
                @foreach ($rows as $i => $r)
                    <li class="flex flex-wrap items-center gap-3 py-2"><input type="hidden" name="rows[{{ $i }}][floor]" value="{{ $r['floor'] }}">
                        <span class="w-20 shrink-0 text-sm text-gray-600">{{ $r['floor'] === 0 ? __('flats.ground') : __('flats.floor_n', ['n' => Display::number($r['floor'])]) }}</span>
                        <input name="rows[{{ $i }}][number]" value="{{ old("rows.$i.number", $r['number']) }}" maxlength="20" class="input w-28" aria-label="{{ __('flats.fields.number') }}">
                        <input name="rows[{{ $i }}][sq_ft]" value="{{ old("rows.$i.sq_ft", Display::number($ask['sq_ft'])) }}" inputmode="numeric" class="input w-28 text-right" aria-label="{{ __('flats.fields.sq_ft') }}" placeholder="{{ __('flats.fields.sq_ft') }}">
                        @if ($r['there'])<span class="text-xs text-amber-800">{{ __('flats.many.there') }}</span>@endif
                        @foreach (['number', 'sq_ft'] as $f)@error("rows.$i.$f")<p class="error w-full" role="alert">{{ $message }}</p>@enderror @endforeach</li>
                @endforeach
            </ul>
            <button type="submit" class="btn-primary mt-4">{{ __('flats.many.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
