{{-- M79.09 One payment to an employee (/panel/staff_payments/{id}). Needs $payment, $runs. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="Display::digits($payment->number)">
    <a href="{{ route('panel.staff_book.show', $payment->employee) }}" class="btn-link !px-0">← {{ $payment->employee->displayName() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('staff_payments.title') }} {{ Display::digits($payment->number) }}</h1>
    <section class="card max-w-3xl">
        <p class="text-2xl font-bold">{{ Money::show($payment->amount_paisa) }}</p>
        <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
            <dt class="text-gray-500">{{ __('staff_payments.fields.employee') }}</dt><dd>{{ $payment->employee->displayName() }}</dd>
            <dt class="text-gray-500">{{ __('staff_payments.fields.state') }}</dt><dd>{{ __('staff_payments.states.'.$payment->state) }}</dd>
            <dt class="text-gray-500">{{ __('staff_payments.fields.day') }}</dt><dd>{{ Display::date($payment->paid_on) }}</dd>
            <dt class="text-gray-500">{{ __('staff_payments.fields.account_id') }}</dt><dd>{{ $payment->account->label() }}</dd>
            @if ($payment->reference)<dt class="text-gray-500">{{ __('staff_payments.fields.reference') }}</dt><dd>{{ $payment->reference }}</dd>@endif
            <dt class="text-gray-500">{{ __('staff_payments.for') }}</dt><dd>@foreach ($runs as $run)<span class="block">{{ $run['label'] }}: {{ Money::show($run['paisa']) }}</span>@endforeach @if (($rest = $payment->amount_paisa - $runs->sum('paisa')) > 0)<span class="block">{{ __('staff_payments.for_other') }}: {{ Money::show($rest) }}</span>@endif</dd>
            @if ($payment->note)<dt class="text-gray-500">{{ __('staff_payments.fields.note') }}</dt><dd>{{ $payment->note }}</dd>@endif
            <dt class="text-gray-500">{{ __('staff_payments.fields.by') }}</dt><dd>{{ $payment->writer?->name ?? '—' }}</dd>
            @unless ($payment->isDone())<dt class="text-gray-500">{{ __('staff_payments.states.undone') }}</dt><dd>{{ __('staff_payments.undo.was', ['name' => $payment->undoer?->name ?? '—', 'day' => Display::date($payment->undone_at?->timezone('Asia/Dhaka'))]) }}: {{ $payment->undone_reason }}</dd>@endunless
        </dl>
    </section>
    @if ($payment->isDone())
        @allowed('hr.salary.pay')
            <section class="card mt-4 max-w-3xl" aria-labelledby="undo-title"><h2 id="undo-title" class="font-semibold">{{ __('staff_payments.undo.title') }}</h2><p class="help">{{ __('staff_payments.undo.help') }}</p>
                <form method="POST" action="{{ route('panel.staff_payments.undo', $payment) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-[14rem] flex-1"><x-form.text name="reason" :label="__('staff_payments.fields.reason')" maxlength="200" required /></div><button type="submit" class="btn-danger">{{ __('staff_payments.undo.do') }}</button></form></section>
        @endallowed
    @endif
</x-layouts.panel>
