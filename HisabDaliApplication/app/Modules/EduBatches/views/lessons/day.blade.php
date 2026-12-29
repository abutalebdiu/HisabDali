{{-- M74.01 One day of a lesson is off, or takes place on another day. Written by hand (batch 43). Needs $batch, $lesson, $days (Y-m-d), $day (chosen or ''), $rooms. --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; $a = Lessons::more($lesson); $what = old('what') === 'move' ? 'move' : 'off';
    $options = []; foreach ($days as $d) { $options[$d] = Display::date(CarbonImmutable::parse($d)).' ('.__('coaching_batches.weekdays.'.Lessons::weekday($d)).')'; } @endphp
<x-layouts.panel :title="__('coaching_batches.form.day')">
    <a href="{{ route('panel.coaching_batches.show', $batch) }}" class="btn-link !px-0">← {{ $batch->name() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('coaching_batches.form.day') }}</h1>
    <p class="mb-3 text-gray-600">{{ Lessons::text($lesson) }}</p>
    @if ($days === [])<p class="card max-w-xl text-gray-600">{{ __('coaching_batches.none.days') }}</p>
    @else
        <form method="POST" action="{{ route('panel.coaching_batches.lessons.off', $lesson) }}" class="card max-w-xl space-y-4" novalidate>@csrf
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.select name="day" :label="__('coaching_batches.fields.day')" :options="$options" :value="$day === '' ? $days[0] : $day" required />
            <x-form.text name="why" :label="__('coaching_batches.fields.why')" :help="__('coaching_batches.help.why')" maxlength="120" required />
            <fieldset class="space-y-2"><legend class="label">{{ __('coaching_batches.fields.what') }}</legend>
                @foreach (['off', 'move'] as $w)<label class="flex items-center gap-2 py-1"><input type="radio" name="what" value="{{ $w }}" @checked($what === $w) class="size-5 border-gray-300 text-emerald-600 focus:ring-emerald-600">{{ __('coaching_batches.what.'.$w) }}</label>@endforeach</fieldset>
            <div class="space-y-4 border-l-2 border-gray-200 pl-4">
                <x-form.date name="new_day" :label="__('coaching_batches.fields.new_day')" />
                <div class="grid grid-cols-2 gap-4"><x-form.text type="time" name="new_from" :label="__('coaching_batches.fields.new_from')" :value="$a['from']" /><x-form.text type="time" name="new_until" :label="__('coaching_batches.fields.new_until')" :value="$a['until']" /></div>
                <x-form.text name="new_room" :label="__('coaching_batches.fields.new_room')" :value="$a['room'] ?? null" maxlength="40" list="lesson_rooms" />
                <datalist id="lesson_rooms">@foreach ($rooms as $r)<option value="{{ $r }}"></option>@endforeach</datalist>
            </div>
            @include('edu_batches::partials.ask')
            <button type="submit" class="btn-primary !py-3">{{ __('coaching_batches.buttons.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
