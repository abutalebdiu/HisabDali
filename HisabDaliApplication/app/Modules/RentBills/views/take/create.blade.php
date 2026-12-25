{{-- M55.03 Money of one tenant. Needs what TakeController::create gives. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\Months; $due = $account['due']; @endphp
<x-layouts.panel :title="__('rent_bills.take.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_bills.take.title') }}: {{ $tenancy->unit->fullLabel() }}</h1><p class="mb-3 mt-1 text-sm text-gray-600">{{ $tenancy->party?->name }}</p>
    @include('rent_bills::partials.nav', ['at' => 'receipts'])
    @foreach (['tenancy', 'form_key'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <div @class(['mb-3 max-w-2xl rounded-lg px-3 py-2 text-sm', 'bg-amber-50 text-amber-900' => $due > 0, 'bg-gray-50 text-gray-700' => $due <= 0])>
        @if ($due > 0)<strong>{{ __('rent_bills.take.owes', ['sum' => SheetList::sum($due)]) }}</strong><ul>@if ($account['before'] > 0)<li>{{ __('rent_bills.take.before') }}: {{ SheetList::sum($account['before']) }}</li>@endif @foreach ($account['open'] as $o)<li>{{ Months::label($o['month']) }}@if ($o['bill']->kind !== 'month'), {{ __('rent_bills.options.kind.'.$o['bill']->kind) }}@endif: {{ SheetList::sum($o['left']) }}</li>@endforeach</ul>
        @elseif ($due < 0){{ __('rent_bills.take.ahead', ['sum' => SheetList::sum(-$due)]) }}
        @else{{ __('rent_bills.take.even') }}@endif
    </div>
    <form method="POST" action="{{ route('panel.rent_bills.take.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}"><input type="hidden" name="tenancy" value="{{ $tenancy->getKey() }}">
        <x-form.number name="sum" :label="__('rent_bills.fields.sum')" :value="$due > 0 ? preg_replace('/\.00$/', '', Money::toTaka($due)) : null" :help="__('rent_bills.take.help')" class="!text-lg" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('rent_bills.fields.account_id')" :options="$accounts" :value="$cash" required /><x-form.date name="day" :label="__('rent_bills.fields.day')" :value="$today" required /></div>
        <x-form.text name="words" :label="__('rent_bills.take.words')" maxlength="200" />
        <button type="submit" class="btn-primary !px-6 !py-3 !text-base">{{ __('rent_bills.take.button') }}</button>
        @if ($may['advance'])<p class="help">{{ __('rent_bills.take.not_advance') }}</p>@endif
    </form>
</x-layouts.panel>
