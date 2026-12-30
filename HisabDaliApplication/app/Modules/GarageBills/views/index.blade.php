{{-- M84.03 Bills of a garage (/panel/garage_bills?tab=…&q=…). Needs $tab, $tabs, $words, $jobs (ready without a bill), $bills, $money (by job), $from, $to, $sum. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $nothing = ($jobs === null || $jobs->isEmpty()) && ($bills === null || $bills->isEmpty()); @endphp
<x-layouts.panel :title="__('garage_bills.title')">
    @include('garage_bills::partials.nav', ['at' => 'bills'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_bills.title') }}</h1>
    <form method="GET" action="{{ route('panel.garage_bills.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('garage_bills.search') }}" aria-label="{{ __('garage_bills.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($words !== '')<p class="mb-3 text-sm">{{ __('garage_bills.found', ['q' => $words]) }} · <a href="{{ route('panel.garage_bills.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('garage_bills.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.garage_bills.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-gray-800 text-white' => $one === $tab, 'bg-gray-100 text-gray-700' => $one !== $tab])>{{ __('garage_bills.tabs.'.$one) }}</a>@endforeach</nav>
        @if ($tab === 'all')<form method="GET" action="{{ route('panel.garage_bills.index') }}" class="mb-3 flex max-w-xl flex-wrap items-end gap-2"><input type="hidden" name="tab" value="all">
            <div><label for="b_from" class="label">{{ __('garage_bills.from') }}</label><input id="b_from" type="date" name="from" value="{{ $from }}" class="input"></div><div><label for="b_to" class="label">{{ __('garage_bills.to') }}</label><input id="b_to" type="date" name="to" value="{{ $to }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>@endif
    @endif
    @if ($sum)<p class="mb-3 font-semibold">{{ __('garage_bills.owed_sum', ['sum' => Money::show($sum)]) }}</p>@endif
    @if ($nothing)<p class="card max-w-3xl text-gray-600">{{ __('garage_bills.none.'.($words !== '' ? 'search' : $tab)) }}</p>@endif
    @if ($jobs !== null && $jobs->isNotEmpty())<ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($jobs as $job)
        @php $m = $money[(string) $job->getKey()]; @endphp
        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"><span class="min-w-0"><a href="{{ route('panel.garage_jobs.show', $job) }}" class="font-medium hover:underline">{{ $job->number() }} · {{ $job->vehicle?->label() }}</a><span class="block text-sm text-gray-600">{{ $job->name() }} · {{ Money::show($m['total']) }}@if ($job->ready_at) · {{ __('garage_bills.since', ['day' => Display::date($job->ready_at)]) }}@endif</span></span>
            <a href="{{ route('panel.garage_bills.create', $job) }}" class="btn-primary shrink-0">{{ __('garage_bills.new') }}</a></li>@endforeach</ul>
        @if ($jobs instanceof \Illuminate\Contracts\Pagination\Paginator){{ $jobs->links() }}@endif
    @endif
    @if ($bills !== null && $bills->isNotEmpty())<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($bills as $bill)
        @php $m = $money[(string) $bill->job_id]; @endphp
        <li><a href="{{ route('panel.garage_bills.show', $bill) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $bill->job->number() }} · {{ $bill->job->vehicle?->label() }}</span><span class="block text-sm text-gray-600">{{ $bill->job->name() }} · {{ Display::date($bill->given_on) }}</span></span>
            <span class="shrink-0 text-right"><span class="block">{{ Money::show($m['total']) }}</span><span @class(['block text-sm', 'font-medium text-rose-700' => $m['due'] > 0, 'text-emerald-800' => $m['due'] === 0])>{{ $m['due'] > 0 ? __('garage_bills.left', ['sum' => Money::show($m['due'])]) : __('garage_bills.paid_all') }}</span></span></a></li>@endforeach</ul>
        <div class="mt-3 max-w-3xl">{{ $bills->links() }}</div>
    @endif
</x-layouts.panel>
