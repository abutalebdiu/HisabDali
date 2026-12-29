{{-- M76.01 The doctor does not sit on a day (or some days), or at another time on one day. Needs $places (of several chambers), $day, $sittings (of that day), $today. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; $w = fn (string $k, array $v = []) => __('chamber_hours.'.$k, $v); $what = old('what') === 'moved' ? 'moved' : 'off'; $options = []; foreach ($sittings as $s) { $options[(string) $s->schedule->getKey()] = implode(', ', array_filter([$places[$s->place] ?? null, Hours::span($s->from, $s->until)])); } @endphp
<x-layouts.panel :title="$w('day_off')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.chamber_hours.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('day_off') }}</h1>
    <form method="GET" action="{{ route('panel.chamber_hours.day') }}" class="mb-3 flex max-w-xl items-end gap-2"><div class="grow"><label class="label" for="look_day">{{ $w('fields.day') }}</label><input type="date" id="look_day" name="day" value="{{ $day }}" min="{{ $today }}" class="input"></div><button type="submit" class="btn-secondary">{{ $w('look') }}</button></form>
    <p class="mb-3 font-medium">{{ Hours::dayText($day) }}</p>
    @if ($sittings->isEmpty() || $day < $today)<p class="card max-w-xl text-gray-600">{{ $w('no_sitting') }}</p>
    @else
        <form method="POST" action="{{ route('panel.chamber_hours.off') }}" class="card max-w-xl space-y-4" novalidate>@csrf<input type="hidden" name="day" value="{{ $day }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror @error('day')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if (count($places) > 1)<x-form.select name="place" :label="__('chamber_places.which')" :options="['' => __('chamber_places.all')] + $places" :help="$w('help.place')" />@endif
            @if ($sittings->count() > 1)<x-form.select name="sitting" :label="$w('fields.sitting')" :options="['' => $w('whole_day')] + $options" />@endif
            <fieldset class="space-y-1"><legend class="sr-only">{{ $w('day_off') }}</legend>@foreach (['off', 'moved'] as $k)<label class="flex items-center gap-2 py-1"><input type="radio" name="what" value="{{ $k }}" @checked($what === $k) class="size-5 border-gray-300 text-emerald-600">{{ $w('what.'.$k) }}</label>@endforeach</fieldset>
            <div class="grid grid-cols-2 gap-4 border-l-2 border-gray-200 pl-4"><x-form.text type="time" name="from" :label="$w('fields.new_from')" /><x-form.text type="time" name="until" :label="$w('fields.new_until')" /></div>
            <x-form.text name="why" :label="$w('fields.why')" :help="$w('help.why')" maxlength="60" />
            <x-form.date name="last" :label="$w('fields.off_last')" :help="$w('help.off_last')" />
            @include('chamber_serials::partials.sure')
            <button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
