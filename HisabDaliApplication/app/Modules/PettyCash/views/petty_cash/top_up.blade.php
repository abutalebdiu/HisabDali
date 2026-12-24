{{--
    M13.17 Top up a petty cash box (a transfer, TR). Added by hand. The amount starts
    with what brings the box back to its fixed amount; from cash by default; the
    from-account must hold the amount.
--}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('petty_cash.top_up.title')">
    <a href="{{ route('panel.petty_cash.show', $box) }}" class="btn-link !px-0">← {{ $box->name() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('petty_cash.top_up.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('petty_cash.top_up.intro', ['balance' => Money::show($balance), 'fixed' => Money::show($box->float_amount_paisa)]) }}</p>

    <form method="POST" action="{{ route('panel.petty_cash.top_up.store', $box) }}" class="card space-y-4 max-w-2xl">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="from_account_id" :label="__('petty_cash.top_up.from_account_id')" :value="$defaultSource" :options="$sources" required />
            @include('funds::partials.pick')
            <x-form.number name="amount" :label="__('petty_cash.top_up.amount')" :value="$defaultAmount" required />
            <x-form.date name="date" :label="__('petty_cash.top_up.date')" :value="$today" required />
        </div>
        <x-form.text name="note" :label="__('petty_cash.top_up.note')" maxlength="200" />

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('petty_cash.top_up.save') }}</button>
            <a href="{{ route('panel.petty_cash.show', $box) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
