{{-- M07.03 "অগ্রিম দিন" and "অগ্রিম ফেরত পেলাম", one form for both. Needs what WageAdvanceController::form gives. Written by hand (batch 50). --}}
@php
    use App\Modules\Labour\Support\WageMoney;
    use App\Modules\Ledger\Support\Money;
    $back = $way === 'back';
    $labels = collect($workers)->map(fn ($name, $id) => $name.' · '.match (true) {
        ($out[$id] ?? 0) > 0 => __('workers.advance', ['amount' => Money::show($out[$id])]), ($owed[$id] ?? 0) > 0 => __('workers.owed', ['amount' => Money::show($owed[$id])]), default => __('workers.settled'),
    })->all();
    $party = $picked === null ? '' : (string) $picked->party_id;
    $due = max(0, $owed[$party] ?? 0);
@endphp

<x-layouts.panel :title="__($back ? 'wage_advances.take_back' : 'wage_advances.give')">
    <a href="{{ route('panel.wage_advances.index') }}" class="btn-link !px-0">← {{ __('wage_advances.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __($back ? 'wage_advances.take_back' : 'wage_advances.give') }}</h1>

    @if ($workers === [])
        <p class="card max-w-2xl text-gray-600">{{ __($back ? 'wage_advances.nobody_out' : 'wage_advances.nobody') }}</p>
    @else
    <form method="POST" action="{{ route($back ? 'panel.wage_advances.back.store' : 'panel.wage_advances.store') }}" class="space-y-4 max-w-2xl" novalidate>
        @csrf <input type="hidden" name="key" value="{{ is_string(old('key')) ? old('key') : $key }}">
        @if (! $back && $due > 0)
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ __('wage_advances.asks.owed_first', ['name' => $picked->name(), 'owed' => Money::show($due)]) }}
                @allowed('agri.labor.wage.pay')<a href="{{ route('panel.wage_payments.create', ['worker' => $party]) }}" class="underline">{{ __('wage_advances.pay_first') }}</a>@endallowed</p>
            @if (! isset(((array) session('wage_ask'))['owed_seen']))<input type="hidden" name="owed_seen" value="{{ WageMoney::seen($picked, $due) }}">@endif
        @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.select name="party_id" :label="__($back ? 'wage_advances.fields.from_whom' : 'wage_advances.fields.party_id')" :options="$labels" :value="$party" required /></div>
            <x-form.number name="amount" :label="__('wage_advances.fields.amount')" :value="$back && isset($out[$party]) ? Money::toTaka($out[$party]) : null" :decimals="2" required />
            <x-form.text type="date" name="day" :label="__('wage_advances.fields.day')" :value="$today" :max="$today" required />
            <x-form.select name="account_id" :label="__($back ? 'wage_advances.fields.into' : 'wage_advances.fields.account_id')" :options="$accounts" :value="$defaultAccount" required />
            <div class="sm:col-span-2"><x-form.textarea name="notes" :label="__('wage_advances.fields.notes')" rows="2" maxlength="500" /></div>
        </section>
        @include('labour::partials.wage_ask', ['yes' => __('wage_advances.yes_give')])
        <div class="flex flex-wrap gap-2"><button type="submit" @class([session('wage_ask') ? 'btn-secondary' : 'btn-primary'])>{{ __('wage_advances.save') }}</button> <a href="{{ route('panel.wage_advances.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        @unless ($back)<p class="help">{{ __('wage_advances.give_help') }}</p>@endunless
    </form>
    @endif
</x-layouts.panel>
