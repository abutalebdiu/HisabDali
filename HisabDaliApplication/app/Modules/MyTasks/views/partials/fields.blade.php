{{--
    M56.03 The fields of one task: title, day by a chip, time and reminder, how often, and the rest behind "আরও". Plain radio buttons, so it works without a
    script. Needs $was (TaskInput::was or ::from); $at = "" or "items.0." when a page has more than one (M56.05). Added by hand (batch 34).
--}}
@php
    use App\Modules\MyTasks\Support\TaskSettings;
    use App\Modules\MyTasks\Support\TaskInput;
    use App\Support\Display;
    $at ??= '';
    $w = fn (string $k, array $v = []) => __('my_tasks.'.$k, $v);
    // items.0.title is written items[0][title] in the form.
    $name = fn (string $f) => $at === '' ? $f : preg_replace('/\.([^.]+)/', '[$1]', $at.$f);
    $id = fn (string $f) => str_replace('.', '_', $at.$f);
    $now = fn (string $f) => old($at.$f, $was[$f] ?? null);
    $when = $now('when');
    $repeat = $now('repeat') ?: 'none';
    $days = \App\Support\TickBox::picked($at.'days', $was['days'] ?? []);
    $chip = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-gray-300 bg-white px-3 py-1.5 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50';
    $bad = fn (string ...$fields) => $errors->hasAny(array_map(fn (string $f) => $at.$f, $fields));
    $important = \App\Support\TickBox::on($at.'important', (bool) ($was['important'] ?? false));
@endphp
<div class="space-y-4">
    <div>
        <label for="{{ $id('title') }}" class="label">{{ $w('fields.title') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
        <input type="text" id="{{ $id('title') }}" name="{{ $name('title') }}" value="{{ $now('title') }}" maxlength="{{ TaskSettings::get('title_max') }}" autocomplete="off" placeholder="{{ $w('quick.placeholder') }}" @class(['input !py-3 text-base', 'input-error' => $bad('title')])>
        @error($at.'title')<p class="error" role="alert">{{ $message }}</p>@enderror
    </div>
    <fieldset>
        <legend class="label">{{ $w('fields.when') }}</legend>
        <div class="flex flex-wrap items-center gap-2">
            @foreach (TaskInput::WHEN as $k)
                <label class="{{ $chip }}"><input type="radio" id="{{ $id('when_'.$k) }}" name="{{ $name('when') }}" value="{{ $k }}" @checked($when === $k) class="accent-emerald-600"> {{ $w('when.'.$k) }}</label>
            @endforeach
            <input type="date" name="{{ $name('day') }}" value="{{ $when === 'date' ? $now('day') : '' }}" aria-label="{{ $w('fields.day') }}" class="input !w-auto" oninput="document.getElementById('{{ $id('when_date') }}').checked = true">
        </div>
        @foreach (['when', 'day'] as $f)@error($at.$f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
    </fieldset>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="{{ $id('time') }}" class="label">{{ $w('fields.time') }}</label>
            <input type="time" id="{{ $id('time') }}" name="{{ $name('time') }}" value="{{ $now('time') }}" @class(['input', 'input-error' => $bad('time')])>
            @error($at.'time')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="{{ $id('remind') }}" class="label">{{ $w('fields.remind') }}</label>
            <select id="{{ $id('remind') }}" name="{{ $name('remind') }}" class="input"><option value="">{{ $w('remind.none') }}</option>@foreach (['at', 'hour', 'evening'] as $k)<option value="{{ $k }}" @selected($now('remind') === $k)>{{ $w('remind.'.$k) }}</option>@endforeach</select>
            @error($at.'remind')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="help !mt-1">{{ $w('remind_help', ['morning' => Display::digits(ltrim(substr((string) TaskSettings::get('morning'), 0, 5), '0'))]) }}</p>
    <label class="flex min-h-11 items-center gap-2 text-sm">{{ \App\Support\TickBox::mark($at.'important') }}<input type="checkbox" name="{{ $name('important') }}" value="1" @checked($important) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ $w('fields.important') }}</label>

    <details @if ($repeat !== 'none' || $bad('repeat', 'every', 'days')) open @endif>
        <summary class="cursor-pointer py-1 font-medium">{{ $w('repeat_title') }}</summary>
        <div class="mt-2 space-y-3">
            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $w('fields.repeat') }}">@foreach (['none', 'daily', 'weekly', 'monthly', 'yearly'] as $k)<label class="{{ $chip }}"><input type="radio" name="{{ $name('repeat') }}" value="{{ $k }}" @checked($repeat === $k) class="accent-emerald-600"> {{ $w('repeat.'.$k) }}</label>@endforeach</div>
            @error($at.'repeat')<p class="error" role="alert">{{ $message }}</p>@enderror
            <fieldset><legend class="label">{{ $w('fields.days') }}</legend>{{ \App\Support\TickBox::mark($at.'days') }}
                <div class="flex flex-wrap gap-2">@foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $d)<label class="{{ $chip }}"><input type="checkbox" name="{{ $name('days') }}[]" value="{{ $d }}" @checked(in_array($d, $days, true)) class="accent-emerald-600"> {{ $w('weekdays.'.$d) }}</label>@endforeach</div>
                <p class="help">{{ $w('days_help') }}</p></fieldset>
            <div class="max-w-40"><label for="{{ $id('every') }}" class="label">{{ $w('fields.every') }}</label><input type="text" inputmode="numeric" id="{{ $id('every') }}" name="{{ $name('every') }}" value="{{ Display::number($now('every') ?? 1) }}" autocomplete="off" @class(['input', 'input-error' => $bad('every')])></div>
            @error($at.'every')<p class="error" role="alert">{{ $message }}</p>@enderror
            <p class="help">{{ $w('every_help') }} {{ $w('day_help') }}</p>
        </div>
    </details>

    <details @if ($bad('list', 'steps', 'words') || $now('list') || $now('steps') || $now('words')) open @endif>
        <summary class="cursor-pointer py-1 font-medium">{{ $w('more') }}</summary>
        <div class="mt-2 space-y-3">
            <div><label for="{{ $id('list') }}" class="label">{{ $w('fields.list') }}</label><input type="text" id="{{ $id('list') }}" name="{{ $name('list') }}" value="{{ $now('list') }}" maxlength="{{ TaskSettings::get('list_max') }}" class="input max-w-xs"><p class="help">{{ $w('list_help') }}</p>@error($at.'list')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            <div><label for="{{ $id('steps') }}" class="label">{{ $w('fields.steps') }}</label><textarea id="{{ $id('steps') }}" name="{{ $name('steps') }}" rows="4" maxlength="1500" class="input">{{ $now('steps') }}</textarea><p class="help">{{ $w('steps_help') }}</p>@error($at.'steps')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            <div><label for="{{ $id('words') }}" class="label">{{ $w('fields.words') }}</label><textarea id="{{ $id('words') }}" name="{{ $name('words') }}" rows="2" maxlength="{{ TaskSettings::get('words_max') }}" class="input">{{ $now('words') }}</textarea>@error($at.'words')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
        </div>
    </details>
</div>
