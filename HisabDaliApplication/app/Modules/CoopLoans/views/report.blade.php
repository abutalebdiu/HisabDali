{{-- M49.03 Loans of members in a time (/panel/coop_loans/report). Needs what CoopLoanMoneyController::report gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('coop_loans.report.title')">
    @include('coop_loans::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['keep' => []])
    <p class="mb-2 text-sm text-gray-600">{{ __('coop_loans.report.as_of', ['day' => Display::date(CarbonImmutable::parse($day))]) }}</p>
    <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        @foreach (['out' => $sums['left_loan'], 'charge_left' => $sums['left_charge'], 'due' => $sums['due'], 'got' => $sums['back'] + $sums['charge_got'], 'given' => $sums['given_now'], 'let' => $sums['let']] as $key => $sum)<div><dt class="text-gray-600">{{ __('coop_loans.report.'.$key) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::signed($sum) }}</dd>@if ($key === 'got')<dd class="text-xs text-gray-600">{{ __('coop_loans.report.got_split', ['loan' => Money::signed($sums['back']), 'charge' => Money::signed($sums['charge_got'])]) }}</dd>@endif</div>@endforeach</dl>
    @if (array_sum($buckets) > 0)<section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('coop_loans.report.late_title') }}</h2><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach ($buckets as $key => $sum)<div><dt class="text-gray-600">{{ __('coop_loans.report.buckets.'.$key) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($sum) }}</dd></div>@endforeach</dl></section>@endif
    @include('reports::partials.table', ['money' => true, 'empty' => __('coop_loans.report.none')])
</x-layouts.panel>
