{{-- M61.04 One form of the page of an advance: a thing that happened. Needs $kind, $advance, $accounts, $cash, $today, $sum (paisa offered, or null); slot fields by kind. Its boxes keep what was typed only when this very form was refused. Written by hand (batch 37). --}}
@php
    use App\Modules\SackAdvances\Models\SackAdvanceStep; use Illuminate\Support\Str;
    $mine = old('kind') === $kind; $money = isset(SackAdvanceStep::MONEY[$kind]); $was = fn (string $key, $start = '') => $mine && is_string(old($key)) ? old($key) : $start;
    $err = fn (string $key) => $mine ? $errors->first($key) : ''; $id = 'step_'.$kind;
@endphp
<details class="card text-sm print:hidden" id="{{ $id }}" @if ($mine) open @endif><summary class="min-h-6 cursor-pointer font-medium text-emerald-800">{{ __('sack_advances.steps.do.'.$kind) }}</summary>
    <form method="POST" action="{{ route('panel.sack_advances.steps.store', $advance) }}" class="mt-3 space-y-3" novalidate>
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="form_key" value="{{ $was('form_key', (string) Str::uuid()) }}">
        <p class="text-gray-600">{{ __('sack_advances.steps.help.'.$kind) }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            @if ($kind !== 'freed')<div><label for="{{ $id }}_amount" class="label">{{ __('sack_advances.fields.'.($kind === 'said' ? 'owed' : 'amount_step')) }} <span class="text-red-600">*</span></label><input type="text" inputmode="decimal" id="{{ $id }}_amount" name="amount" value="{{ $was('amount', $sum === null ? '' : \App\Support\Display::number($sum / 100)) }}" class="input" autocomplete="off">@if ($err('amount'))<p class="error">{{ $err('amount') }}</p>@endif</div>@endif
            <div><label for="{{ $id }}_day" class="label">{{ __('sack_advances.fields.on_day') }} <span class="text-red-600">*</span></label><input type="date" id="{{ $id }}_day" name="on_day" value="{{ $was('on_day', $today) }}" max="{{ $today }}" class="input">@if ($err('on_day'))<p class="error">{{ $err('on_day') }}</p>@endif</div>
            @if ($money)<div><label for="{{ $id }}_account" class="label">{{ __('sack_advances.fields.account_'.SackAdvanceStep::MONEY[$kind]) }}</label><select id="{{ $id }}_account" name="account_id" class="input">@foreach ($accounts as $account => $name)<option value="{{ $account }}" @selected($was('account_id', $cash) === (string) $account)>{{ $name }}</option>@endforeach</select>@if ($err('account_id'))<p class="error">{{ $err('account_id') }}</p>@endif</div>
            @else<div><label for="{{ $id }}_who" class="label">{{ __('sack_advances.fields.who') }} <span class="text-red-600">*</span></label><input type="text" id="{{ $id }}_who" name="who" value="{{ $was('who') }}" maxlength="80" class="input">@if ($err('who'))<p class="error">{{ $err('who') }}</p>@endif</div>@endif
            <div><label for="{{ $id }}_note" class="label">{{ __('sack_advances.fields.step_note') }}</label><input type="text" id="{{ $id }}_note" name="step_note" value="{{ $was('step_note') }}" maxlength="200" class="input"></div>
        </div>
        @if ($kind === 'freed')
            <label class="flex min-h-11 items-center gap-2"><input type="checkbox" name="all" value="1" class="h-5 w-5 accent-emerald-600" @checked($mine && old('all'))> {{ __('sack_advances.steps.all') }}</label>
            <p class="text-gray-600">{{ __('sack_advances.steps.some') }}</p>
            @foreach ($lots->where('held', '>', 0) as $l)<div class="flex items-end gap-3"><label for="go_{{ $l->cold_lot_id }}" class="grow">{{ __('sack_advances.lot', ['no' => \App\Support\Display::number($l->lot->slip_no)]) }} · {{ __('sack_advances.held_n', ['n' => \App\Support\Display::number($l->held)]) }}</label><input type="text" inputmode="numeric" id="go_{{ $l->cold_lot_id }}" name="sacks[{{ $l->cold_lot_id }}]" value="{{ $mine && is_string(old('sacks.'.$l->cold_lot_id)) ? old('sacks.'.$l->cold_lot_id) : '' }}" class="input !w-28" autocomplete="off"></div>@endforeach
            @if ($err('sacks'))<p class="error">{{ $err('sacks') }}</p>@endif
        @endif
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</details>
