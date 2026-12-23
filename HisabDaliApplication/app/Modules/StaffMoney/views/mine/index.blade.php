{{-- M79.09, M79.06 My pay and advances (/panel/my_salary), for an employee with a login. Needs $me, $owed, $out, $from, $to, $book, $advances, $left, $settings, $thisMonth. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('staff_money.mine.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_money.mine.title') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $me->displayName() }} · {{ Display::digits($me->number) }}. {{ __('staff_money.mine.intro') }}</p>
    @error('money')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror
    @include('staff_money::partials.figures', ['mine' => true])
    {{-- Batch 26 (M79.10): the provident fund and the tax kept, where the business has them. --}}
    @if (\App\Modules\StaffFunds\Support\FundSettings::isOn($me->business, 'pf') || \App\Modules\StaffFunds\Support\FundSettings::isOn($me->business, 'tax'))<p class="mb-4"><a href="{{ route('panel.my_fund.index') }}" class="btn-secondary">{{ __('staff_funds.mine.link') }}</a></p>@endif

    <section class="card mb-4 max-w-3xl text-sm" aria-labelledby="adv-title"><h2 id="adv-title" class="mb-2 font-semibold">{{ __('staff_money.mine.advances') }}</h2>
        @forelse ($advances as $advance)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 py-2 first:border-0"><span>{{ Display::digits($advance->number) }} · {{ Money::show($advance->amount_paisa) }} · {{ __('staff_advances.a_month', ['amount' => Money::show($advance->instalment_paisa)]) }}@if ($advance->isGiven()) · <span class="font-medium">{{ __('staff_money.mine.left', ['amount' => Money::show($left[(string) $advance->id])]) }}</span>@endif @if ($advance->cancel_reason ?? $advance->decision_note)<span class="block text-xs text-gray-600">{{ $advance->cancel_reason ?? $advance->decision_note }}</span>@endif</span>
                <span class="flex items-center gap-2">@include('staff_money::partials.state')@if ($advance->isAsked())<form method="POST" action="{{ route('panel.my_salary.withdraw', $advance) }}">@csrf<button type="submit" class="btn-link">{{ __('staff_money.mine.withdraw') }}</button></form>@endif</span></div>
        @empty<p class="text-gray-600">{{ __('staff_money.mine.none') }}</p>@endforelse
    </section>

    @if ($settings['self_ask'] && ! $me->isLeft())
        <section class="card mb-4 max-w-3xl" aria-labelledby="ask-title"><h2 id="ask-title" class="mb-3 font-semibold">{{ __('staff_money.mine.ask') }}</h2>
            <form method="POST" action="{{ route('panel.my_salary.ask') }}" class="grid gap-4 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="plan_by" value="months">
                <x-form.number name="amount" :label="__('staff_advances.fields.amount')" required /><x-form.number name="months" :label="__('staff_advances.fields.months')" :value="1" :decimals="0" required /><x-form.text type="month" name="first_month" :label="__('staff_advances.fields.first_month')" :value="$thisMonth" required /><x-form.textarea name="reason" :label="__('staff_advances.fields.reason')" maxlength="200" :help="__('staff_advances.help.reason')" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('staff_money.mine.send') }}</button></div></form></section>
    @endif

    <form method="GET" action="{{ route('panel.my_salary.index') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div><label for="from" class="label">{{ __('staff_money.from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="to" class="label">{{ __('staff_money.to') }}</label><input type="date" id="to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
    </form>
    <h2 class="mb-2 font-semibold">{{ __('staff_money.statement') }}</h2>
    <div class="card overflow-x-auto p-0">@include('staff_money::partials.statement')</div>
    <p class="help">{{ __('staff_money.mine.wrong') }}</p>
</x-layouts.panel>
