{{-- M20.02 Disputes about the seller's orders (/panel/disputes). Needs $disputes, $tab, $counts, $search, $stops. Added by hand (batch 16). --}}
@php use App\Modules\Disputes\Support\DisputeSettings; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.panel :title="__('dispute.menu')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('dispute.menu') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('dispute.panel.intro', ['hours' => Display::number((int) DisputeSettings::get('answer_hours'))]) }}</p>
    @if ($stops)<p class="mb-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ __('sellers.not_publish.dispute') }}</p>@endif
    @include('sellers::partials.status_tabs', ['route' => 'panel.disputes.index', 'statuses' => __('dispute.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])

    <form method="GET" action="{{ route('panel.disputes.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('dispute.panel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.disputes.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($disputes->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('dispute.panel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($disputes as $dispute)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.disputes.show', $dispute->number) }}" class="btn-link !px-0 font-mono">{{ $dispute->number }}</a> <span class="font-medium">{{ $dispute->wantsLabel() }}</span>
                        <span class="block text-gray-600">{{ $dispute->order?->buyer_name }} · {{ $dispute->order?->number }} · {{ $time($dispute->opened_at) }}</span></span>
                    @include('disputes::partials.state')
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $disputes->links() }}</div>
    @endif
</x-layouts.panel>
