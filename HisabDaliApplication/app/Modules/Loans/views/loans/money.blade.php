{{--
    M13.05 Money on a loan (PG-A71). Added by hand. "back": instalment paid
    (LP: principal + interest or charge, FR-M13.05-06) or money received back
    (LC: principal + interest received + a cost of receiving, FR-M13.05-07);
    "more": taken again or given again (LR or LG, FR-M13.05-10). The balance
    now and the next instalment are shown; the interest field starts with the
    previous payment's interest or the flat charge per instalment.
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    $key = $action === 'more' ? ($loan->isTaken() ? 'more_taken' : 'more_given') : ($loan->isTaken() ? 'back_taken' : 'back_given');
@endphp
<x-layouts.panel :title="__('loans.money.'.$key)">
    <a href="{{ route('panel.loans.show', $loan) }}" class="btn-link !px-0">← {{ $loan->code }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('loans.money.'.$key) }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $loan->party?->name }} · {{ $loan->name }}</p>
    @include('coop_loans::partials.to_page')

    <div class="grid grid-cols-2 gap-3 mb-4 max-w-xl">
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('loans.fields.balance') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ Display::money(Num::taka(max(0, $balance))) }}</p>
        </div>
        @if ($next)
            <div class="card !p-4">
                <p class="text-xs text-gray-500">{{ __('loans.plan.next') }}</p>
                <p class="text-lg font-semibold mt-0.5">{{ Display::money(Num::taka($next['amount'] - $next['paid'])) }}</p>
                <p class="text-xs text-gray-500">{{ Display::date(\Carbon\CarbonImmutable::parse($next['due_on'])) }}</p>
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('panel.loans.money.store', $loan) }}" class="card space-y-4 max-w-2xl">
        @csrf
        <input type="hidden" name="action" value="{{ $action }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.date name="voucher_date" :label="__('loans.fields.voucher_date')" :value="\App\Modules\Loans\Support\LoanSettings::today()" required />
            <x-form.select name="account_id" :label="__('loans.money.account_'.($action === 'more' ? ($loan->isTaken() ? 'in' : 'out') : ($loan->isTaken() ? 'out' : 'in')))" :value="$defaultAccount" required :options="$accounts" />
            {{-- Batch 32: only where funds are kept apart. --}}
            @include('funds::partials.pick')
            <x-form.number name="principal" :label="__('loans.fields.principal')" :value="$action === 'back' && $next ? Num::taka(min(max(0, $balance), max(0, $next['amount'] - $next['paid'] - $suggestedInterest))) : null" :decimals="2" :help="$action === 'back' ? __('loans.help.principal_back') : null" />
            @if ($action === 'back')
                @unless ($loan->isDadon()){{-- Batch 42 (M72.03): no interest on money given ahead at a kiln. --}}
                <x-form.number name="interest" :label="__($loan->isTaken() ? 'loans.fields.interest' : 'loans.fields.interest_received')" :value="$suggestedInterest ? Num::taka($suggestedInterest) : null" :decimals="2" :help="__('loans.help.interest')" />
                @endunless
                @unless ($loan->isTaken())
                    <x-form.number name="cost" :label="__('loans.fields.cost')" :decimals="2" :help="__('loans.help.cost')" />
                @endunless
            @elseif ($loan->isTaken())
                <x-form.number name="fee" :label="__('loans.fields.fee')" :decimals="2" :help="__('loans.help.fee')" />
            @endif
        </div>
        <x-form.textarea name="notes" :label="__('loans.fields.notes')" maxlength="500" />

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('loans.save') }}</button>
            <a href="{{ route('panel.loans.show', $loan) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
