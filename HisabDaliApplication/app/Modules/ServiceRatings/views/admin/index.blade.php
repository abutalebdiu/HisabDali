{{-- M81.12 Ratings of services at HisabDali (/admin/service_ratings). Needs $rows (ratings, marks or steps, by tab), $tab, $counts, $search. Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceRatings\Support\RatingRules; use App\Support\Access\Access;
    $board = Access::allows('admin.service_booking.view'); $may = Access::allows('admin.service_rating.moderate');
@endphp
<x-layouts.admin :title="__('service_rating.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('service_rating.admin.title') }}</h1>
        @allowed('admin.service.view')<a href="{{ route('admin.services.settings') }}#rating" class="btn-secondary">{{ __('service_rating.admin.rules') }}</a>@endallowed
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('service_rating.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.service_ratings.index', 'statuses' => __('service_rating.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.service_ratings.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('service_rating.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.service_ratings.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('service_rating.admin.empty') : __('ui.no_match') }}</p>
    @elseif ($tab === 'objections')
        <ul class="space-y-3">
            @foreach ($rows as $mark)
                <li class="card">
                    <p class="mb-1 text-sm text-gray-600">{{ __('service_rating.marks.sides.'.$mark->side) }}@if ($mark->provider) · <a href="{{ route('admin.service_ratings.provider', $mark->service_provider_id) }}" class="text-indigo-700 hover:underline">{{ $mark->provider->name }}</a>@endif</p>
                    @include('service_ratings::partials.mark', ['link' => $board && $mark->booking ? route('admin.service_board.show', $mark->booking->number) : null])
                    @if ($may)<div class="mt-2">@include('service_ratings::partials.mark_forms')</div>@endif
                </li>
            @endforeach
        </ul>
    @elseif ($tab === 'standing')
        <ul class="space-y-3">@foreach ($rows as $step)<li class="card"><p class="mb-1 font-medium"><a href="{{ route('admin.service_ratings.provider', $step->service_provider_id) }}" class="text-indigo-700 hover:underline">{{ $step->provider?->name }}</a> <span class="font-mono text-xs text-gray-500">{{ $step->provider?->number }}</span></p>@include('service_ratings::partials.step')</li>@endforeach</ul>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('service_rating.admin.columns.job') }}</th><th>{{ __('service_rating.admin.columns.about') }}</th><th>{{ __('service_rating.admin.columns.rating') }}</th><th>{{ __('service_rating.admin.columns.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.service_ratings.show', $row->getKey()) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->booking?->number }}</a><span class="block text-xs text-gray-500">{{ W::time($row->written_at) }}</span></td>
                            <td>{{ $row->side === 'buyer' ? $row->provider?->name : __('service_rating.admin.the_buyer') }}<span class="block text-xs text-gray-500">{{ $row->booking?->words() }}</span></td>
                            <td class="max-w-sm">@include('service_ratings::partials.stars', ['stars' => $row->stars])<span class="block break-words text-gray-700">{{ Illuminate\Support\Str::limit((string) ($row->body ?? implode(', ', $row->wordLabels())), 120) }}</span></td>
                            <td>{{ $row->isHidden() ? __('service_rating.hidden_because', ['reason' => __('service_rating.reasons.'.$row->hidden_reason)]) : ($row->report_state ? __('service_rating.report_states.'.$row->report_state).' ('.__('service_rating.reasons.'.$row->report_reason).')' : __('service_rating.admin.'.($row->isOpen() ? 'shown' : 'closed'))) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.admin>
