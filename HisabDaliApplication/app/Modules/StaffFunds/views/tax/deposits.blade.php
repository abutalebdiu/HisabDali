{{-- M79.10 Kept tax and its deposits (/panel/staff_funds/deposits). Needs $months, $open, $accounts, $account, $today, $key, $deposits. Added by hand (batch 26). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Modules\StaffFunds\Support\FundSettings; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $c = fn (string $k) => __('salary_tax.columns.'.$k); $f = fn (string $k) => __('salary_tax.deposit_fields.'.$k); $pay = Access::allows('hr.fund.pay');
    $first = $open === [] ? null : end($open);
    $choices = collect($open)->mapWithKeys(fn ($m) => [$m['month'] => MonthClose::label($m['month']).' · '.Money::show($m['left'])])->all();
    $returns = collect(FundSettings::get('returns'))->map(fn ($d) => Display::digits(substr($d, 3).'-'.substr($d, 0, 2)))->join(', ');
@endphp
<x-layouts.panel :title="__('salary_tax.deposits')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salary_tax.deposits') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salary_tax.deposits_intro') }}</p>
    @include('staff_funds::partials.nav', ['at' => 'deposits'])
    @if ($months === [])<p class="card text-gray-600">{{ __('salary_tax.deposit_none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('salary_tax.certificate.month') }}</th><th class="text-right">{{ $c('kept') }}</th><th class="text-right">{{ $c('given') }}</th><th class="text-right">{{ $c('left') }}</th><th>{{ $c('last_day') }}</th></tr></thead>
            <tbody>@foreach ($months as $m)<tr><td>{{ MonthClose::label($m['month']) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($m['kept']) }}</td><td class="whitespace-nowrap text-right">{{ $m['given'] ? Money::show($m['given']) : '—' }}</td><td class="whitespace-nowrap text-right font-medium">{{ $m['left'] ? Money::show($m['left']) : '—' }}</td>
                <td class="whitespace-nowrap">@if ($m['left'] > 0){{ Display::date(Carbon::parse($m['last_day'])) }}@if ($m['late']) <span class="text-rose-700">{{ __('salary_tax.late') }}</span>@endif @else{{ __('salary_tax.deposits_done') }}@endif</td></tr>@endforeach</tbody></table></div>
        <p class="help">{{ __('salary_tax.deposit_day_help') }} {{ __('salary_tax.returns', ['days' => $returns]) }}</p>
    @endif
    @if ($pay && $open !== [])
        <section class="card mt-4 max-w-4xl" aria-labelledby="new-title"><h2 id="new-title" class="mb-3 font-semibold">{{ __('salary_tax.deposit_new') }}</h2>
            <form method="POST" action="{{ route('panel.staff_funds.deposits.store') }}" class="grid gap-4 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
                <x-form.select name="month" :label="$f('month')" :options="$choices" :value="$first['month']" required /><x-form.number name="amount" :label="$f('amount')" :value="Money::toTaka($first['left'])" required />
                <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
                <x-form.text name="challan_no" :label="$f('challan_no')" maxlength="60" required /><x-form.date name="challan_on" :label="$f('challan_on')" :value="$today" :max="$today" required />
                <x-form.text name="note" :label="$f('note')" maxlength="200" /><div class="self-end"><button type="submit" class="btn-primary">{{ __('salary_tax.deposit_new') }}</button></div></form></section>
    @endif
    @if ($deposits->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ __('staff_funds.pf.last') }}</h2>
        <div class="card overflow-x-auto p-0"><table class="table"><tbody>@foreach ($deposits as $d)<tr @class(['text-gray-500' => $d->undone_at])><td class="whitespace-nowrap">{{ Display::date($d->voucher?->voucher_date) }}</td><td>{{ Display::digits((string) $d->voucher?->number) }} · {{ MonthClose::label($d->month) }}<span class="block text-xs text-gray-500">{{ $f('challan_no') }} {{ $d->challan_no }}, {{ Display::date($d->challan_on) }}</span></td><td class="whitespace-nowrap text-right font-medium">{{ Money::show($d->amount_paisa) }}</td>
            <td class="text-right">@if ($d->undone_at){{ __('staff_funds.columns.undone') }}@elseif ($pay)@include('staff_funds::partials.undo', ['action' => route('panel.staff_funds.undo', $d->voucher_id)])@endif</td></tr>@endforeach</tbody></table></div><div class="mt-3">{{ $deposits->links() }}</div>
    @endif
</x-layouts.panel>
