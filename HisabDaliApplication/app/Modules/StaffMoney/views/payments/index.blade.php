{{-- M79.09 Payments to employees (/panel/staff_payments). Needs $payments, $sum, $from, $to. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('staff_payments.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_payments.title') }}</h1><p class="mt-1 text-sm text-gray-600">{{ __('staff_payments.intro') }}</p></div>
        @allowed('hr.salary.pay')<a href="{{ route('panel.staff_payments.create') }}" class="btn-primary">{{ __('staff_payments.new') }}</a>@endallowed
    </div>
    @include('hr::partials.nav', ['at' => 'staff_book'])
    @include('staff_money::partials.links', ['at' => 'staff_payments.title'])
    <form method="GET" action="{{ route('panel.staff_payments.index') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div><label for="from" class="label">{{ __('staff_money.from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="to" class="label">{{ __('staff_money.to') }}</label><input type="date" id="to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
        <p class="text-sm text-gray-600">{{ __('staff_payments.sum') }}: <span class="font-semibold text-gray-900">{{ Money::show($sum) }}</span></p>
    </form>
    @if ($payments->isEmpty())<p class="card text-gray-600">{{ __('staff_payments.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('staff_payments.fields.day') }}</th><th>{{ __('staff_payments.fields.employee') }}</th><th>{{ __('staff_payments.fields.account_id') }}</th><th class="text-right">{{ __('staff_payments.fields.amount') }}</th><th></th></tr></thead>
            <tbody>@foreach ($payments as $payment)
                <tr @class(['text-gray-500' => ! $payment->isDone()])>
                    <td class="whitespace-nowrap">{{ Display::date($payment->paid_on) }}<span class="block text-xs text-gray-500">{{ Display::digits($payment->number) }}</span></td><td>{{ $payment->employee->displayName() }}</td><td>{{ $payment->account->label() }}</td>
                    <td class="whitespace-nowrap text-right">{{ Money::show($payment->amount_paisa) }}@unless ($payment->isDone())<span class="block text-xs">{{ __('staff_payments.states.undone') }}</span>@endunless</td>
                    <td class="text-right"><a href="{{ route('panel.staff_payments.show', $payment) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                </tr>
            @endforeach</tbody>
        </table></div>
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.panel>
