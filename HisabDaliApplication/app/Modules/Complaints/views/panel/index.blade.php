{{-- M20.01 Complaints about the seller's orders (/panel/complaints). Needs $complaints, $tab, $counts, $search. Added by hand (batch 15). --}}
@php use App\Modules\Complaints\Support\ComplaintSettings; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.panel :title="__('complaint.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('complaint.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('complaint.panel.intro', ['hours' => Display::number((int) ComplaintSettings::get('seller_hours'))]) }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'panel.complaints.index', 'statuses' => __('complaint.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])

    <form method="GET" action="{{ route('panel.complaints.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('complaint.panel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.complaints.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($complaints->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('complaint.panel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($complaints as $complaint)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.complaints.show', $complaint->number) }}" class="btn-link !px-0 font-mono">{{ $complaint->number }}</a> <span class="font-medium">{{ $complaint->kindLabel() }}</span>
                        <span class="block text-gray-600">{{ $complaint->person_name }} · {{ $complaint->order?->number }} · {{ $time($complaint->opened_at) }}</span></span>
                    @include('complaints::partials.state')
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $complaints->links() }}</div>
    @endif
</x-layouts.panel>
