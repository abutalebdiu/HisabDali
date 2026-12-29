{{-- M73.05 Money somebody gives. Needs $givers, $party, $words, $kind, $accounts, $funds (id => name), $fund, $today, $key. Added by hand (batch 43). --}}
@php
    use App\Modules\SchoolGifts\Models\SchoolGift; use App\Modules\SchoolGifts\Support\Gifts;
    $w = fn (string $k, array $v = []) => __('school_gifts.'.$k, $v); $f = fn (string $k) => __('school_gifts.fields.'.$k);
    $now = (string) old('kind', $kind); $account = (string) old('account_id', array_key_first($accounts)); $chosen = (string) old('fund_id', $fund ?? Gifts::AUTO);
@endphp
<x-layouts.panel :title="$w('gift.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.school_gifts.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('gift.title') }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.school_gifts.create'), 'keep' => array_filter(['kind' => $kind, 'fund' => $fund])])
    <form method="POST" action="{{ route('panel.school_gifts.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <x-form.number name="amount" :label="$f('amount')" required class="text-xl" />
        <fieldset><legend class="label">{{ $f('kind') }} <span class="text-red-600">*</span></legend>
            <div class="grid grid-cols-3 gap-2">@foreach (SchoolGift::KINDS as $one)<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5" @checked($now === $one)> {{ $w('kinds.'.$one) }}</label>@endforeach</div>
            <p class="help">{{ $w('gift.kind_help') }}</p>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        @include('mosque_donations::partials.who', ['nameless' => true])
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label for="account_id" class="label">{{ $f('account_id') }} <span class="text-red-600">*</span></label>
                <select id="account_id" name="account_id" @class(['input', 'input-error' => $errors->has('account_id')])>@foreach ($accounts as $id => $name)<option value="{{ $id }}" @selected($account === (string) $id)>{{ $name }}</option>@endforeach</select>@error('account_id')<p class="error">{{ $message }}</p>@enderror</div>
            <x-form.date name="day" :label="$f('day')" :value="$today" required />
            @if ($funds !== [])
                <div class="sm:col-span-2"><label for="fund_id" class="label">{{ $f('fund_id') }}</label>
                    <select id="fund_id" name="fund_id" @class(['input', 'input-error' => $errors->has('fund_id')])><option value="{{ Gifts::AUTO }}" @selected($chosen === Gifts::AUTO)>{{ $w('gift.auto') }}</option>@foreach ($funds as $id => $name)<option value="{{ $id }}" @selected($chosen === (string) $id)>{{ $name }}</option>@endforeach</select>
                    <p class="help">{{ $w('gift.fund_help') }}</p>@error('fund_id')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
        </div>
        @include('mosque_donations::partials.ask', ['name' => 'zakat_yes', 'label' => $w('gift.zakat_yes')])
        <x-form.text name="words" :label="$f('words')" maxlength="200" :help="$w('gift.words_help')" />
        <x-form.checkbox name="hide_name" :label="$f('hide_name')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('actions.save') }}</button><a href="{{ route('panel.school_gifts.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <div class="mt-4 max-w-2xl text-sm text-gray-600"><p class="font-medium text-gray-800">{{ $w('gift.abroad') }}</p><p class="mt-1">{{ __('club_foreign.rules.lines.0') }}</p><p class="mt-1 text-xs">{{ __('club_foreign.rules.source') }}</p></div>
</x-layouts.panel>
