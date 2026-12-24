{{-- M79.06 Give an advance, or set instalments for one that stands on the books already (/panel/staff_advances/create). Needs $employee, $employees, $loose, $room, $accounts, $account, $today, $thisMonth, $key. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('staff_advances.new')">
    <a href="{{ $employee ? route('panel.staff_book.show', $employee) : route('panel.staff_advances.index') }}" class="btn-link !px-0">← {{ $employee?->displayName() ?? __('staff_advances.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('staff_advances.new') }}</h1>
    @error('money')<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($employee)<p class="card mb-3 max-w-3xl text-sm">{{ $room === null ? __('staff_advances.help.room_unknown') : ($room > 0 ? __('staff_advances.help.room', ['amount' => Money::show($room)]) : __('staff_advances.help.room_none')) }}</p>@endif
    <form method="POST" action="{{ route('panel.staff_advances.store') }}" class="card max-w-3xl" novalidate>
        @csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="employee_id" :label="__('staff_advances.fields.employee_id')" :options="$employees" :value="$employee?->id" required />
            <x-form.number name="amount" :label="__('staff_advances.fields.amount')" required />
            <x-form.select name="account_id" :label="__('staff_advances.fields.account_id')" :options="$accounts" :value="$account" required />
            @include('funds::partials.pick')
            <x-form.date name="day" :label="__('staff_advances.fields.day')" :value="$today" :max="$today" required />
            @include('staff_money::partials.plan_fields', ['values' => ['months' => 1]])
            <x-form.textarea name="reason" :label="__('staff_advances.fields.reason')" maxlength="200" :help="__('staff_advances.help.reason')" />
        </div>
        <button type="submit" class="btn-primary mt-6">{{ __('staff_advances.new') }}</button>
    </form>
    @if ($loose > 0)
        <section id="before" class="card mt-6 max-w-3xl" aria-labelledby="before-title"><h2 id="before-title" class="font-semibold">{{ __('staff_advances.adopt.title') }}: {{ Money::show($loose) }}</h2><p class="help mb-3">{{ __('staff_advances.adopt.help') }}</p>
            <form method="POST" action="{{ route('panel.staff_advances.adopt') }}" class="grid gap-4 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="employee_id" value="{{ $employee->id }}">
                <x-form.number name="amount" id="before_amount" :label="__('staff_advances.fields.amount')" :value="Money::toTaka($loose)" required />
                <x-form.number name="months" id="before_months" :label="__('staff_advances.fields.months')" :value="1" :decimals="0" required />
                <x-form.text type="month" name="first_month" id="before_month" :label="__('staff_advances.fields.first_month')" :value="$thisMonth" required />
                <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('staff_advances.adopt.do') }}</button></div>
            </form></section>
    @endif
</x-layouts.panel>
