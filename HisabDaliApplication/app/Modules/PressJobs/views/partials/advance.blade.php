{{-- M46.03 The advance of a job: agreed, came, missing, and money taken right here. Needs $job, $quotation, $advance (JobAdvance::of), $way, $accounts, $cash; only for who may see prices. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PressRates\Support\{PressSettings, PressWords}; use App\Support\Access\Access; use App\Support\Display; $wrong = $errors->hasAny(['payments', 'payments.0.amount', 'payments.0.account_id', 'voucher_date']); @endphp
<div class="mt-3 border-t border-gray-100 pt-3" id="advance"><h3 class="font-medium">{{ __('press_jobs.advance.title') }}</h3>
    @if ($advance['agreed'] !== null)
        <dl class="mt-1 divide-y divide-gray-100">@foreach (['agreed', 'came', 'missing'] as $k)<div class="flex justify-between gap-3 py-1"><dt>{{ __('press_jobs.advance.'.$k) }}</dt><dd @class(['tabular-nums', 'font-semibold text-amber-800' => $k === 'missing' && $advance[$k] > 0])>{{ Money::show($advance[$k]) }}</dd></div>@endforeach</dl>
        @if ($advance['shared'] > 0)<p class="help">{{ __('press_jobs.advance.shared', ['n' => Display::number($advance['shared'])]) }}</p>@endif
    @else<p class="mt-1 text-sm text-gray-600">{{ __('press_jobs.advance.none') }}</p>@endif
    @if ($advance['papers']->isNotEmpty())<p class="mt-1 text-sm">{{ __('press_jobs.advance.papers') }}: @foreach ($advance['papers'] as $paper)@if (Access::allows('core.sales.collection.view'))<a href="{{ route('panel.collections.show', $paper->voucher_id) }}" class="underline">{{ $paper->voucher->number }}, {{ Money::show((int) $paper->amount_paisa) }}</a>@else{{ $paper->voucher->number }}, {{ Money::show((int) $paper->amount_paisa) }}@endif @unless ($loop->last) · @endunless @endforeach</p>@endif
    @if ($way !== null)
        <details class="mt-2" @if ($wrong) open @endif><summary class="btn-primary cursor-pointer">{{ __('press_jobs.money.advance') }}</summary>
            <form method="POST" action="{{ route('panel.press_jobs.advance', $job) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf @include('sync::partials.idempotency_key')
                @if ($way !== 'take')<p class="help sm:col-span-2">{{ __($way === 'make' ? 'press_jobs.advance.makes' : 'press_jobs.advance.orders', ['number' => $quotation?->displayNumber() ?? '']) }}</p>@endif
                @error('payments')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
                <x-form.number name="payments[0][amount]" :label="__('press_jobs.advance.amount')" :value="$advance['missing'] > 0 ? PressWords::box($advance['missing']) : null" required /><x-form.select name="payments[0][account_id]" :label="__('quotations.invoice.payment_account')" :value="$cash" :options="$accounts" required />
                <x-form.date name="voucher_date" :label="__('quotations.advance.date')" :value="PressSettings::today()" required /><div class="sm:col-span-2"><button type="submit" class="btn-primary !py-3 text-base">{{ __('press_jobs.money.advance') }}</button></div></form></details>
    @endif
    @if ($job->state !== 'cancelled')@allowed('service.press.job.manage')
        <details class="mt-2" @if ($errors->has('advance')) open @endif><summary class="cursor-pointer text-sm text-emerald-800 underline">{{ __('press_jobs.advance.change') }}</summary>
            <form method="POST" action="{{ route('panel.press_jobs.advance.agree', $job) }}" class="mt-2 flex max-w-md flex-wrap items-end gap-2" novalidate>@csrf @method('PUT')<x-form.number name="advance" :label="__('press_jobs.advance.sum')" :value="PressWords::box($job->advance_paisa)" :help="__('press_jobs.advance.sum_help')" /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
    @endallowed @endif
</div>
