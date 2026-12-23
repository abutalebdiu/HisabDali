{{-- M38.04 The form to let a driver off or give a due up. Needs what drivers.show has. Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; use Illuminate\Support\Str;
    $choices = collect($parts)->whereNotNull('row')->reverse()->take(60)->mapWithKeys(fn ($p) => [$p['row'] => Display::date(Carbon::parse($p['day'])).', '.($vehicles[$p['asset']] ?? '').': '.Money::show($p['left'])])->all();
    $kindNow = $driver->isLeft() && in_array('write_off', $kinds, true) ? 'write_off' : $kinds[0];
    $for = old('for', $let);
@endphp
<details class="card mb-3 scroll-mt-4" id="let-off" @if ($let !== null || $driver->isLeft() || $errors->hasAny(['kind', 'for', 'vehicle', 'let_amount', 'let_day', 'why', 'let_late', 'let_key'])) open @endif>
    <summary class="cursor-pointer font-medium">{{ __('daily_arrears.let.title') }}</summary>
    @foreach ($kinds as $kind)<p class="help">{{ __('daily_arrears.let.'.$kind.'_help') }}</p>@endforeach
    @if ($limits !== null)<p class="help">{{ __('daily_arrears.let.limit', ['once' => Money::show($limits['once']), 'month' => Money::show($limits['month']), 'used' => Money::show($limits['used'])]) }}</p>@endif
    <form method="POST" action="{{ route('panel.daily_deposits.let_offs.store', $driver) }}" class="mt-3 grid gap-3 sm:grid-cols-3" novalidate>
        @csrf
        <input type="hidden" name="let_key" value="{{ old('let_key') ?? Str::uuid() }}">
        <fieldset class="sm:col-span-3"><legend class="label">{{ __('daily_arrears.fields.kind') }}</legend>
            <div class="flex flex-wrap gap-4 text-sm">@foreach ($kinds as $kind)<label class="flex items-center gap-2"><input type="radio" name="kind" value="{{ $kind }}" @checked(old('kind', $kindNow) === $kind)> {{ __('daily_arrears.kinds.'.$kind) }}</label>@endforeach</div>
            @error('kind')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <div><label for="for" class="label">{{ __('daily_arrears.fields.for') }}</label>
            <select id="for" name="for" class="input"><option value="">{{ __('daily_arrears.let.old') }}: {{ Money::show($now) }}</option>@foreach ($choices as $value => $text)<option value="{{ $value }}" @selected($for === $value)>{{ $text }}</option>@endforeach</select>
            @error('for')<p class="error">{{ $message }}</p>@enderror</div>
        <x-form.number name="let_amount" :label="__('daily_arrears.fields.let_amount')" required />
        @if ($vehicles !== [])
            <div><label for="vehicle" class="label">{{ __('daily_arrears.fields.vehicle') }}</label>
                <select id="vehicle" name="vehicle" class="input"><option value="">{{ __('daily_arrears.let.no_vehicle') }}</option>@foreach ($vehicles as $value => $text)<option value="{{ $value }}" @selected(old('vehicle') === $value)>{{ $text }}</option>@endforeach</select>
                <p class="help">{{ __('daily_arrears.let.vehicle_help') }}</p>@error('vehicle')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        <x-form.date name="let_day" :label="__('daily_arrears.fields.let_day')" :value="$today" min="{{ $first }}" max="{{ $today }}" required />
        <div class="sm:col-span-2"><x-form.text name="why" :label="__('daily_arrears.fields.why')" maxlength="200" required /></div>
        @if ($lateAsk)<div class="sm:col-span-3"><x-form.text name="let_late" :label="__('daily_backdated.ask')" :help="__('daily_backdated.ask_help_form')" maxlength="200" /></div>@endif
        <div class="sm:col-span-3"><button type="submit" class="btn-primary">{{ __('daily_arrears.let.save') }}</button>@error('let_key')<p class="error">{{ $message }}</p>@enderror</div>
    </form>
</details>
