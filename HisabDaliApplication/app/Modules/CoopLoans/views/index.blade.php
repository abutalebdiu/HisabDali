{{-- M49.03 Requests and loans of members (/panel/coop_loans); while the gate is shut it says why. Needs what CoopLoanController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopLoans\Support\LoanList; use App\Modules\CoopLoans\Support\LoanTerms; use App\Modules\Ledger\Support\Money; use App\Support\Display; $total = array_sum($counts); @endphp
<x-layouts.panel :title="__('coop_loans.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_loans.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_loans.intro') }}</p></div>
        @if ($why === '')@allowed('community.association.loan.record')<a href="{{ route('panel.coop_loans.create') }}" class="btn-primary">+ {{ __('coop_loans.new') }}</a>@endallowed @endif
    </div>
    @if ($why !== '')@include('coop_loans::partials.shut')@endif
    @include('coop_loans::partials.nav', ['at' => 'loans'])
    @if ($total > 0 || $why === '')
        <form method="GET" action="{{ route('panel.coop_loans.index') }}" class="mb-3 flex flex-wrap gap-2" role="search"><input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $words }}" class="input min-w-0 flex-1 sm:max-w-md" placeholder="{{ __('coop_loans.search') }}" aria-label="{{ __('coop_loans.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach ($counts as $key => $n)<a href="{{ route('panel.coop_loans.index', array_filter(['tab' => $key, 'q' => $words])) }}" @if ($key === $tab) aria-current="true" @endif @class(['underline', 'font-semibold no-underline' => $key === $tab])>{{ __('coop_loans.tabs.'.$key) }} ({{ Display::number($n) }})</a>@endforeach</p>
        @if ($loans->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : __('coop_loans.none.'.$tab) }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">
                @foreach ($loans as $loan)
                    @php $f = $figures[(string) $loan->getKey()] ?? null; $state = LoanList::state($loan, $f); @endphp
                    <li><a href="{{ route('panel.coop_loans.show', $loan) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $loan->party?->name }}</span><span class="block text-gray-600">{{ $loan->numberLabel() }} · {{ Display::date($loan->asked_on) }}</span><span class="mt-1 block">@include('coop_loans::partials.state')</span></span>
                        <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($loan->amount_paisa) }}</span>
                            @if ($f !== null && $f['left'] > 0)<span class="block text-xs text-gray-700">{{ __('coop_loans.member.left', ['sum' => Money::show($f['left'])]) }}</span>@if ($f['late'] > 0)<span class="block text-xs text-amber-800">{{ __('coop_loans.member.late', ['sum' => Money::show($f['late'])]) }}</span>@endif @endif</span></a></li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $loans->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
