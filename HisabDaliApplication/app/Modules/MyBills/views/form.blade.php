{{-- M56.01 A bill in three questions; the rest behind "more". Needs $bill, $places, $headings, $loans (a line about loans). Added by hand (batch 34). --}}
@php
    use App\Modules\MyBills\Support\MyBills; use App\Modules\Stock\Support\Num; use App\Support\TickBox;
    $new = ! $bill->exists; $kind = (string) old('kind', $bill->bill_kind); $sum = $bill->isFixed() ? $bill->amount_paisa : $bill->estimated_paisa; $how = old('amount_kind', $bill->amount_kind);
    $more = $errors->hasAny(['remind', 'frequency', 'month_of_year', 'expense_account_id', 'payment_account_id', 'ends_on']) || ! $new;
@endphp
<x-layouts.panel :title="__('my_bills.kinds.'.$kind)">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.my_bills.create') : route('panel.my_bills.show', $bill) }}" class="btn-link !px-0">← {{ $new ? __('my_bills.which') : $bill->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('my_bills.kinds.'.$kind) }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    @if ($loans)<p class="mb-3 max-w-2xl rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('my_bills.loan_hint') }} <a href="{{ route('panel.loans.index') }}" class="underline">{{ __('my_bills.loan_open') }}</a></p>@endif
    <form method="POST" action="{{ $new ? route('panel.my_bills.store') : route('panel.my_bills.update', $bill) }}" class="card max-w-2xl space-y-4" novalidate>@csrf @if (! $new)@method('PUT')@endif
        <input type="hidden" name="kind" value="{{ $kind }}">@error('kind')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.text name="name" :label="__('my_bills.fields.name')" :value="$bill->name ?? __('my_bills.kinds.'.$kind)" :help="__('my_bills.form.name')" required maxlength="80" />
        <fieldset><legend class="label">{{ __('my_bills.form.sum') }}</legend>
            <div class="mb-2 flex flex-wrap gap-2">@foreach (['fixed', 'variable'] as $k)<label class="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="amount_kind" value="{{ $k }}" class="h-5 w-5" @checked($how === $k)> {{ __('my_bills.form.'.$k) }}</label>@endforeach</div>@error('amount_kind')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.number name="amount" :label="__('my_bills.fields.amount')" :value="$sum === null ? null : Num::taka((int) $sum)" :decimals="2" :help="__('my_bills.form.amount')" /></fieldset>
        <x-form.number name="day" :label="__('my_bills.fields.day')" :value="$bill->day_of_month" :decimals="0" :help="__('my_bills.form.day')" required />
        @if ($new)<label class="flex items-start gap-2">{{ TickBox::mark('this_month') }}<input type="checkbox" name="this_month" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300" @checked(TickBox::on('this_month'))> <span>{{ __('my_bills.fields.this_month') }}<span class="help block">{{ __('my_bills.form.this_month') }}</span></span></label>@endif
        <details @if ($more) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('my_bills.form.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.number name="remind" :label="__('my_bills.fields.remind')" :value="$bill->ahead_days ?? MyBills::get('remind_start')" :decimals="0" :help="__('my_bills.form.remind')" />
                <x-form.select name="frequency" :label="__('my_bills.fields.frequency')" :value="$bill->frequency" :options="__('my_bills.options.frequency')" />
                <x-form.select name="month_of_year" :label="__('my_bills.fields.month_of_year')" :value="$bill->month_of_year" :options="['' => __('my_bills.form.pick_month')] + __('recurring_bills.months')" :help="__('my_bills.form.month_of_year')" />
                <x-form.date name="ends_on" :label="__('my_bills.fields.ends_on')" :value="$bill->ends_on?->toDateString()" :help="__('my_bills.form.ends_on')" />
                <x-form.select name="payment_account_id" :label="__('my_bills.fields.payment_account_id')" :value="$bill->payment_account_id" :options="['' => __('my_bills.form.any_place')] + $places" />
                <x-form.select name="expense_account_id" :label="__('my_bills.fields.expense_account_id')" :value="$bill->expense_account_id" :options="['' => __('my_bills.form.any_heading')] + $headings" />
            </div></details>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        @if (! $new)<p class="help">{{ __('my_bills.form.later') }}</p>@endif
    </form>
</x-layouts.panel>
