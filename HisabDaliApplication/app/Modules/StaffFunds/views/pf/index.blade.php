{{-- M79.10 The provident fund (/panel/staff_funds/pf): the register, new members, interest, money to the fund's bank. Needs $rows, $sums, $ledger, $set, $on, $others, $accounts, $account, $today, $keys, $batches. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $p = fn (string $k, array $v = []) => __('staff_funds.pf.'.$k, $v); $f = fn (string $k) => __('staff_funds.fields.'.$k); $h = fn (string $k) => __('staff_funds.help.'.$k); $pay = Access::allows('hr.fund.pay'); $manage = Access::allows('hr.fund.manage');
@endphp
<x-layouts.panel :title="$p('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $p('title') }}</h1>
    @include('staff_funds::partials.nav', ['at' => 'pf'])
    @if ($on)@include('staff_funds::partials.law', ['part' => 'pf'])@else @include('staff_funds::partials.off', ['part' => 'pf'])@endif
    @if ($sums['held'] !== $ledger)<p class="card mb-4 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ $p('differs', ['register' => Money::signed($sums['held']), 'ledger' => Money::signed($ledger)]) }}</p>@endif
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $p('none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('staff_funds.columns.name') }}</th><th class="text-right">{{ $f('own') }}</th><th class="text-right">{{ $f('business') }}</th><th class="text-right">{{ $p('total') }}</th><th class="text-right">{{ $p('held') }}</th><th class="text-right">{{ $p('fund') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr><td><a href="{{ route('panel.staff_funds.pf.show', $row['employee']) }}" class="font-medium text-emerald-700 hover:underline">{{ $row['employee']->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($row['employee']->number) }} · {{ $row['member'] ? $p('since', ['day' => Display::date($row['member']->from_on)]) : $p('not_member') }}</span></td>
                @foreach ([$row['own'], $row['business'], $row['own'] + $row['business'], $row['held'], $row['fund']] as $v)<td class="whitespace-nowrap text-right">{{ $v ? Money::signed($v) : '—' }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td>{{ $p('total') }}</td>@foreach ([$sums['own'], $sums['business'], $sums['own'] + $sums['business'], $sums['held'], $sums['fund']] as $v)<td class="whitespace-nowrap text-right">{{ Money::signed($v) }}</td>@endforeach</tr></tfoot></table></div>
    @endif
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @if ($manage && $on && $others->isNotEmpty())
            <details class="card !mt-0" @if ($errors->has('people') || $errors->has('from_on')) open @endif><summary class="cursor-pointer font-semibold">{{ $p('join_many') }}</summary><p class="help my-2">{{ $p('join_help', ['months' => Display::number($set['pf_min_months'])]) }}</p>
                <form method="POST" action="{{ route('panel.staff_funds.pf.join_many') }}" class="space-y-3" novalidate>@csrf @error('people')<p class="error">{{ $message }}</p>@enderror
                    <div class="grid gap-1 sm:grid-cols-2">@foreach ($others as $o)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="people[]" value="{{ $o['employee']->id }}" class="h-5 w-5 rounded border-gray-300" @checked(in_array((string) $o['employee']->id, (array) old('people', []), true))> <span>{{ $o['employee']->displayName() }} <span class="text-xs text-gray-500">{{ $p('months', ['count' => Display::number($o['months'])]) }}</span></span></label>@endforeach</div>
                    <x-form.date name="from_on" :label="$f('from_on')" :value="$today" :max="$today" required /><button type="submit" class="btn-primary">{{ $p('join') }}</button></form></details>
        @endif
        @if ($pay && $rows->isNotEmpty())
            <details class="card !mt-0"><summary class="cursor-pointer font-semibold">{{ $p('move') }}</summary><p class="help my-2">{{ $h('move') }}</p>
                <form method="POST" action="{{ route('panel.staff_funds.pf.move') }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="key" value="{{ $keys[0] }}"><x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" id="move_day" :label="$f('day')" :value="$today" :max="$today" required /><x-form.text name="note" id="move_note" :label="$f('note')" maxlength="200" /><button type="submit" class="btn-primary">{{ $p('move') }}</button></form></details>
            <details class="card !mt-0" @if ($errors->has('amount') || $errors->has('place')) open @endif><summary class="cursor-pointer font-semibold">{{ $p('interest') }}</summary><p class="help my-2">{{ $h('interest') }}</p>
                <form method="POST" action="{{ route('panel.staff_funds.pf.interest') }}" class="space-y-3" novalidate>@csrf<input type="hidden" name="key" value="{{ $keys[1] }}"><x-form.number name="amount" :label="$f('amount')" required /><x-form.select name="place" :label="$f('place')" :options="$h('place')" :value="$sums['fund'] > 0 ? 'fund' : 'books'" required /><x-form.date name="day" id="interest_day" :label="$f('day')" :value="$today" :max="$today" required /><x-form.text name="note" id="interest_note" :label="$f('note')" maxlength="200" /><button type="submit" class="btn-primary">{{ $p('interest') }}</button></form></details>
        @endif
    </div>
    @if ($batches->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ $p('last') }}</h2>
        <div class="card overflow-x-auto p-0"><table class="table"><tbody>@foreach ($batches as $b)<tr><td class="whitespace-nowrap">{{ Display::date(Carbon::parse($b->day)) }}</td><td>{{ __('staff_funds.kinds.'.$b->kind) }} <span class="text-xs text-gray-500">{{ Display::number($b->people) }} {{ __('staff_funds.columns.people') }} · {{ __('staff_funds.help.place.'.$b->place) }}</span></td><td class="whitespace-nowrap text-right font-medium">{{ Money::show((int) $b->amount) }}</td>
            <td class="text-right">@if ($pay)@include('staff_funds::partials.undo', ['action' => $b->voucher_id ? route('panel.staff_funds.undo', $b->voucher_id) : route('panel.staff_funds.pf.undo_rows', $b->batch)])@endif</td></tr>@endforeach</tbody></table></div>
    @endif
</x-layouts.panel>
