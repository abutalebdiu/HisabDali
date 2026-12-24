{{-- M48.02 Where the money came in, the fund on wish, and the day. Needs $accounts, $funds, $day; $auto (true: the kind decides at first; $autoWords for other words), $dayHelp on wish. Added by hand (batch 30). --}}
@php $f = fn (string $k) => __('mosque_donations.fields.'.$k); $account = (string) old('account_id', array_key_first($accounts)); $chosen = (string) old('fund_id', ($auto ?? false) ? 'auto' : ''); @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div><label for="account_id" class="label">{{ $f('account_id') }} <span class="text-red-600">*</span></label>
        <select id="account_id" name="account_id" @class(['input', 'input-error' => $errors->has('account_id')])>@foreach ($accounts as $id => $name)<option value="{{ $id }}" @selected($account === (string) $id)>{{ $name }}</option>@endforeach</select>
        @error('account_id')<p class="error">{{ $message }}</p>@enderror</div>
    <x-form.date name="day" :label="$f('day')" :value="$day" :help="$dayHelp ?? null" required />
    @if ($funds !== [])
        <div class="sm:col-span-2"><label for="fund_id" class="label">{{ $f('fund_id') }}</label>
            <select id="fund_id" name="fund_id" @class(['input', 'input-error' => $errors->has('fund_id')])>
                @if ($auto ?? false)<option value="auto" @selected($chosen === 'auto')>{{ $autoWords ?? __('mosque_donations.gift.auto') }}</option>@endif
                @foreach ($funds as $id => $name)<option value="{{ $id }}" @selected($chosen === (string) $id)>{{ $name }}</option>@endforeach
            </select>
            @isset($fundHelp)<p class="help">{{ $fundHelp }}</p>@endisset
            @error('fund_id')<p class="error">{{ $message }}</p>@enderror</div>
    @endif
</div>
