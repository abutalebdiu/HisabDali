{{-- M60.03 Commission of a company: off what is owed, in money, or both. Needs $company, $most, $today, $formKey, $mayCash, $accounts, $cashAccount, $targets, $target. Written by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('company_dues.bonus.new')">
    <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-link !px-0">← {{ $company->party->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('company_dues.bonus.new') }}: {{ $company->party->name }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('company_dues.bonus.help') }}</p>
    <form method="POST" action="{{ route('panel.company_dues.bonuses.store', $company->party_id) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.date name="done_on" :label="__('company_dues.bonus.fields.done_on')" :value="$today" :max="$today" required />
            @if ($targets !== [])<x-form.select name="company_target_id" :label="__('company_dues.bonus.fields.company_target_id')" :options="$targets" :value="$target" />@endif
        </div>
        <x-form.number name="against" :label="__('company_dues.bonus.fields.against')" :decimals="2" :help="$most > 0 ? __('company_dues.bonus.most', ['sum' => Money::show($most)]) : __('company_dues.bonus.nothing_owed')" />
        @if ($mayCash)
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="cash" :label="__('company_dues.bonus.fields.cash')" :decimals="2" />
                <x-form.select name="account_id" :label="__('company_dues.bonus.fields.account_id')" :options="$accounts" :value="$cashAccount" />
            </div>
        @else<p class="text-sm text-gray-600">{{ __('company_dues.bonus.ask_income') }}</p>@endif
        <x-form.text name="note" :label="__('company_dues.bonus.fields.note')" maxlength="300" />
        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
