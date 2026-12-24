{{-- M49.02 Paying savings back (/panel/coop_savings/member/…/back). Needs what MemberSavingController::back gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\Savings; use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_savings.back.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_savings.back.title') }}: {{ $number ? Display::number($number).'. ' : '' }}{{ $party->name }}</h1>
    @include('coop_savings::partials.nav')
    <form method="POST" action="{{ route('panel.coop_savings.back.store', $party) }}" class="card max-w-xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <p class="text-sm">{{ __('coop_savings.member.balance') }}: <strong class="text-lg tabular-nums">{{ SheetList::sum($balance) }}</strong></p>
        @if ($loan > 0)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('coop_savings.errors.loan_open', ['name' => $party->name, 'sum' => SheetList::sum($loan)]) }}</p>@endif
        @if ($limit !== null)<p class="text-sm text-gray-700">{{ __('coop_savings.back.second', ['sum' => SheetList::sum($limit)]) }}</p>@endif
        @if (count($series) > 1)<x-form.select name="series" :label="__('coop_savings.fields.series')" :options="collect($series)->map(fn ($sum, $key) => ($names[$key] ?? Savings::name($key)).' ('.SheetList::sum($sum).')')->all()" required />
        @else<input type="hidden" name="series" value="{{ array_key_first($series) ?? 'main' }}">@endif
        <x-form.number name="sum" :label="__('coop_savings.back.sum')" required />
        <x-form.select name="account_id" :label="__('coop_savings.back.account')" :options="$accounts" :value="$account" required />
        <x-form.date name="day" :label="__('coop_savings.fields.day')" :value="$today" required />
        <x-form.text name="note" :label="__('coop_savings.fields.note')" maxlength="150" />
        @error('yes')<p class="alert-error" role="alert">{{ $message }}</p><label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="yes" value="1" class="h-6 w-6 rounded border-gray-300"> {{ __('coop_savings.back.yes') }}</label>@enderror
        <button type="submit" class="btn-primary">{{ __('coop_savings.buttons.pay_back') }}</button>
    </form>
    <p class="help mt-3 max-w-xl">{{ __('coop_savings.profit_later') }}</p>
</x-layouts.panel>
