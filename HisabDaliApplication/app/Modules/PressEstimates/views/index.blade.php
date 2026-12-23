{{-- M46.02 Estimates of a press (/panel/press_estimates). Prices only, never a cost. Needs $estimates, $words, $any. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_estimates.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_estimates.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('press_estimates.intro') }}</p></div>
        @allowed('service.press.estimate.create')<a href="{{ route('panel.press_estimates.create') }}" class="btn-primary !py-3 text-base">+ {{ __('press_estimates.new') }}</a>@endallowed
    </div>
    @include('press_rates::partials.nav', ['at' => 'estimates'])
    <form method="GET" action="{{ route('panel.press_estimates.index') }}" class="mb-4 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('press_estimates.search') }}" aria-label="{{ __('press_estimates.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($estimates->isEmpty())<p class="card text-gray-600">{{ __($any ? 'press_estimates.none' : 'press_estimates.none_yet') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($estimates as $row)
                <li><a href="{{ route('panel.press_estimates.show', $row) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium text-emerald-800">{{ $row->name }}</span><span class="block text-sm text-gray-600">{{ $row->number() }} · {{ __('press_estimates.kinds.'.$row->kind) }}@if ($row->customer()) · {{ $row->customer() }}@endif</span>
                        <span class="block text-xs text-gray-600">{{ Display::date($row->created_at->timezone('Asia/Dhaka')) }} · {{ $row->liveQuotation() ? __('press_estimates.quote.made', ['number' => $row->liveQuotation()->number]) : __('press_estimates.quote.none') }}</span></span>
                    <span class="shrink-0 text-right text-sm">@foreach ($row->prices() as $one)<span class="block"><span class="text-gray-600">{{ __('press_estimates.pieces', ['n' => Display::number($one['qty'])]) }}</span> <span class="font-semibold">{{ Money::show($one['price']) }}</span></span>@endforeach</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $estimates->links() }}</div>
    @endif
</x-layouts.panel>
