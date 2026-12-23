{{-- M40.03 From income to what is shared. Needs $s (income, cost, late, carried, fee, result, days_run). Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="space-y-1.5 text-sm">
    <div class="flex justify-between gap-3"><dt>{{ __('bus_shares.sums.income') }}</dt><dd>{{ Money::signed($s['income']) }}</dd></div>
    <div class="flex justify-between gap-3"><dt>{{ __('bus_shares.sums.cost') }}</dt><dd>{{ Money::signed(-$s['cost']) }}</dd></div>
    @if ($s['late'] !== 0)<div class="flex justify-between gap-3"><dt>{{ __('bus_shares.sums.late') }}<span class="help block">{{ __('bus_shares.help.late') }}</span></dt><dd class="shrink-0">{{ Money::signed($s['late']) }}</dd></div>@endif
    @if ($s['carried'] !== 0)<div class="flex justify-between gap-3"><dt>{{ __('bus_shares.sums.carried') }}<span class="help block">{{ __('bus_shares.help.carried') }}</span></dt><dd class="shrink-0">{{ Money::signed($s['carried']) }}</dd></div>@endif
    @if ($s['fee'] !== 0)<div class="flex justify-between gap-3"><dt>{{ __('bus_shares.sums.fee') }} <span class="text-xs text-gray-500">({{ __('bus_shares.sums.days_run', ['count' => Display::number($s['days_run'])]) }})</span></dt><dd>{{ Money::signed(-$s['fee']) }}</dd></div>@endif
    <div @class(['flex justify-between gap-3 border-t border-gray-200 pt-2 font-semibold', 'text-amber-800' => $s['result'] < 0])><dt>{{ __($s['result'] < 0 ? 'bus_shares.sums.loss' : 'bus_shares.sums.result') }}</dt><dd>{{ $s['result'] < 0 ? Money::show($s['result']) : Money::signed($s['result']) }}</dd></div>
</dl>
