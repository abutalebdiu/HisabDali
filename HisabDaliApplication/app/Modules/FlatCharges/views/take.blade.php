{{-- M50.02 Money of one flat (/panel/flat_charges/take/...). Needs what TakeController::create gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $title = __('flat_charges.take.title', ['flat' => $flat->label()]); $taka = fn (int $p) => preg_replace('/\.00$/', '', Money::toTaka($p));
@endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @include('flat_charges::partials.nav')
    <div @class(['mb-3 max-w-2xl rounded-lg px-3 py-2 text-sm', 'bg-amber-50 text-amber-900' => $state['owed'] > 0, 'bg-gray-50' => $state['owed'] === 0])>
        @if ($state['owed'] > 0)<strong>{{ __('flat_charges.take.owes', ['sum' => SheetList::sum($state['owed'])]) }}</strong><ul>@foreach (['charge' => $state['charge']['owed'], 'reserve' => $state['reserve']['owed'], 'extra' => array_sum(array_column($state['extra'], 'owed'))] as $kind => $sum)@if ($sum > 0)<li>{{ __('flat_charges.kinds.'.$kind) }}: {{ SheetList::sum($sum) }}</li>@endif @endforeach</ul>
        @else{{ __('flat_charges.take.nothing') }} @if ($state['next']){{ __('flat_charges.take.next', ['sum' => SheetList::sum($state['next']['left']), 'date' => SheetList::date($state['next']['day'])]) }}@endif @endif
    </div>
    @foreach (['rows', 'pick'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('panel.flat_charges.take.store', $flat) }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        <x-form.number name="sum" :label="__('flat_charges.fields.sum')" :value="$ask > 0 ? $taka($ask) : null" :help="__('flat_charges.take.sum_help')" class="!text-lg" />
        @if ($fine['paisa'] > 0)<div class="grid gap-4 sm:grid-cols-2"><x-form.number name="fine" :label="__('flat_charges.fields.fine')" :value="$taka($fine['paisa'])" :help="__('flat_charges.take.fine_help', ['sum' => SheetList::sum($fine['paisa'])])" /><x-form.text name="why" :label="__('flat_charges.fields.why')" maxlength="200" /></div>@endif
        @if ($people === [])<p class="help">{{ __('flat_charges.take.no_party') }}</p>@else<x-form.select name="party_id" :label="__('flat_charges.fields.party_id')" :options="$people" :value="$payer?->getKey()" />@endif
        <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('flat_charges.fields.account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="__('flat_charges.fields.day')" :value="$today" required /></div>
        <details @if (old('only') || old('note') || $errors->hasAny(['only', 'note'])) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('flat_charges.take.more') }}</summary><div class="mt-3 space-y-4">
            <fieldset><legend class="label">{{ __('flat_charges.fields.only') }}</legend>@foreach (__('flat_charges.take.only') as $k => $name)<label class="mt-1 flex items-center gap-2 text-sm"><input type="radio" name="only" value="{{ $k === 'all' ? '' : $k }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked((string) old('only') === ($k === 'all' ? '' : $k))> {{ $name }}</label>@endforeach</fieldset>
            <x-form.text name="note" :label="__('flat_charges.fields.note')" maxlength="150" /></div></details>
        <button type="submit" class="btn-primary !px-6 !py-3 !text-base">{{ __('flat_charges.take.button') }}</button>
    </form>
</x-layouts.panel>
