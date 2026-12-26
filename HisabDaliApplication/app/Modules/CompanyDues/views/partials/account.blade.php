{{-- M60.03 What is owed to a company now: owed, late, next. Needs $account (Companies::accounts) and $company. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($account['they_owe'] > 0)
    <span class="block text-lg font-semibold text-emerald-800">{{ __('company_dues.they_owe', ['sum' => Money::show($account['they_owe'])]) }}</span>
@elseif ($account['owed'] === 0)
    <span class="block font-medium text-gray-700">{{ __('company_dues.even') }}</span>
@else
    <span class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <span><span class="block text-xs text-gray-600">{{ __('company_dues.owed') }}</span><span class="text-lg font-semibold">{{ Money::show($account['owed']) }}</span></span>
        <span><span class="block text-xs text-gray-600">{{ __('company_dues.late') }}</span><span @class(['text-lg font-semibold', 'text-rose-700' => $account['late'] > 0])>{{ $company->pays_in_days === null ? '—' : Money::show($account['late']) }}</span></span>
        <span class="col-span-2 sm:col-span-1"><span class="block text-xs text-gray-600">{{ __('company_dues.next') }}</span><span class="font-medium">@if ($account['next_on']){{ __('company_dues.next_line', ['day' => Display::date(\Carbon\CarbonImmutable::parse($account['next_on'])), 'sum' => Money::show($account['next_sum'])]) }}@elseif ($company->pays_in_days === null){{ __('company_dues.no_days') }}@else—@endif</span></span>
    </span>
@endif
