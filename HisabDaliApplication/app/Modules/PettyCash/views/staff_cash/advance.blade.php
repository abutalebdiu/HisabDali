{{--
    M13.17 Give a staff advance (SV). Added by hand. Only parties with the worker
    role are listed; from the petty cash box by default; today by default.
--}}
<x-layouts.panel :title="__('petty_cash.advance.title')">
    <a href="{{ route('panel.staff_cash.index') }}" class="btn-link !px-0">← {{ __('petty_cash.staff.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('petty_cash.advance.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('petty_cash.advance.intro') }}</p>

    @if ($staff === [])
        <p class="card text-gray-600">{{ __('petty_cash.advance.no_staff') }}</p>
    @else
        <form method="POST" action="{{ route('panel.staff_cash.advance.store') }}" class="card space-y-4 max-w-2xl">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div><x-form.select name="party_id" :label="__('petty_cash.advance.party_id')" :value="$party" :options="['' => __('ui.select_one')] + $staff" required />
                    @include('parties::partials.find_by_mobile', ['for' => 'party_id']) {{-- batch 51 --}}</div>
                <x-form.number name="amount" :label="__('petty_cash.advance.amount')" required />
                <x-form.select name="from_account_id" :label="__('petty_cash.advance.from_account_id')" :value="$defaultSource" :options="$sources" required />
                @include('funds::partials.pick')
                <x-form.date name="given_on" :label="__('petty_cash.advance.given_on')" :value="$today" required />
            </div>
            <x-form.text name="purpose" :label="__('petty_cash.advance.purpose')" maxlength="200" required />

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="submit" class="btn-primary">{{ __('petty_cash.advance.save') }}</button>
                <a href="{{ route('panel.staff_cash.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
            </div>
        </form>
    @endif
</x-layouts.panel>
