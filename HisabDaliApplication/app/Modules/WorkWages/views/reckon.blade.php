{{-- M70.03, M71.03, M72.03 "হিসাব করুন" (/panel/…_wages/reckon?to=…&person=…). Needs what WorkWageReckonController::create gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $again = is_string(old('form_key')); $rows = array_filter($plan['people'], fn ($p) => ! $p['hr'] && ($hrOn || $p['contract']) && ($one !== null || $p['sum'] > 0)); @endphp
<x-layouts.panel :title="__('work_wages.reckon.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('work_wages.reckon.title') }}@if ($one): {{ $one->name }}@endif</h1>
    @include('work_wages::partials.nav', ['at' => 'reckon'])
    <form method="GET" action="{{ route($base.'reckon') }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-2">@if ($one)<input type="hidden" name="person" value="{{ $one->getKey() }}">@endif<div><label for="q_to" class="label">{{ __('work_wages.fields.to') }}</label><input type="date" id="q_to" name="to" value="{{ $to }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('work_wages.buttons.show') }}</button>@if ($one)<a href="{{ route($base.'reckon', ['to' => $to]) }}" class="btn-link">{{ __('work_wages.reckon.everybody') }}</a>@endif</form>
    @include('work_wages::partials.unrated', ['unrated' => $plan['unrated']])
    @foreach (['rows', 'to'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @foreach ($plan['people'] as $p)@if ($p['hr'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('work_wages.hr.text', ['name' => $p['party']->name]) }}</p>@endif @endforeach
    @foreach ($plan['people'] as $p)@if ($p['waits'] > 0 && ! $p['hr'])<p class="mb-3 max-w-3xl text-sm text-amber-900">{{ __('work_wages.reckon.waits', ['name' => $p['party']->name, 'sum' => Money::show($p['waits'])]) }}</p>@endif @endforeach
    @if ($rows === [])<p class="card max-w-3xl text-gray-600">{{ __('work_wages.reckon.none') }}</p>
    @else
        <form method="POST" action="{{ route($base.'reckon.store', array_filter(['person' => $one?->getKey()])) }}" class="max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $again ? old('form_key') : $formKey }}"><input type="hidden" name="to" value="{{ $to }}">
            <p class="text-sm text-gray-600">{{ __('work_wages.reckon.help') }}@if ($hrOn) {{ __('work_wages.reckon.back', ['n' => Display::number((int) \App\Modules\WorkWages\Support\WageSettings::get('months_back'))]) }}@endif</p>
            @foreach ($rows as $id => $p) @php $on = $again ? (bool) old("rows.$id.on") : true; $bad = collect(['', '.add', '.less', '.add_words', '.less_words'])->contains(fn ($x) => $errors->has("rows.$id$x")); @endphp
                <section class="card">
                    <label class="flex items-start gap-3"><input type="checkbox" name="rows[{{ $id }}][on]" value="1" class="mt-1 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($on)><input type="hidden" name="rows[{{ $id }}][seen]" value="{{ $p['sum'] }}">
                        <span class="flex-1"><span class="flex justify-between gap-3"><span class="font-semibold">{{ $p['party']->name }}</span><span class="font-semibold tabular-nums">{{ Money::show($p['sum']) }}</span></span><span class="block text-sm text-gray-600">{{ __('work_wages.n_entries', ['n' => Display::number($p['n'])]) }}@if ($p['owed'] !== 0) · {{ __('work_wages.reckon.'.($p['owed'] > 0 ? 'before' : 'ahead'), ['sum' => Money::show(abs($p['owed']))]) }}@endif</span></span></label>
                    @error("rows.$id")<p class="error" role="alert">{{ $message }}</p>@enderror
                    @if ($p['lines'] !== [])<details class="mt-2" @if ($one) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('work_wages.reckon.entries') }}</summary>@include('work_wages::partials.due_lines', ['lines' => $p['lines'], 'most' => $most])</details>@endif
                    <details class="mt-2" @if ($bad || old("rows.$id.add") || old("rows.$id.less") || $p['lines'] === []) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('work_wages.reckon.hand') }}</summary>
                        <p class="help">{{ __('work_wages.reckon.hand_help') }} {{ __('work_wages.reckon.less_law') }}</p>
                        @foreach (['add', 'less'] as $way)<div class="mt-2 grid grid-cols-[8rem_1fr] gap-2"><x-form.number :name="'rows['.$id.']['.$way.']'" :label="__('work_wages.fields.'.$way)" /><x-form.text :name="'rows['.$id.']['.$way.'_words]'" :label="__('work_wages.fields.words')" maxlength="80" /></div>@endforeach</details>
                </section>
            @endforeach
            <div class="card sticky bottom-2 flex justify-end shadow-lg"><button type="submit" class="btn-primary py-3">{{ __('work_wages.buttons.save_run') }}</button></div>
        </form>
    @endif
</x-layouts.panel>
