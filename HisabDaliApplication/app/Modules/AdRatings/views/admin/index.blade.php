{{-- M80.15 Opinions about people who post ads (/admin/ad_ratings). Needs $ratings, $tab, $counts, $search. Added by hand (batch 24). --}}
@php use App\Support\Access\Access; use App\Support\Display; $day = fn ($at) => $at ? Display::date($at->copy()->timezone('Asia/Dhaka')) : '—'; @endphp
<x-layouts.admin :title="__('ad_rating.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('ad_rating.admin.title') }}</h1>
        @if (Access::allows('admin.ad.view'))<a href="{{ route('admin.ads.settings') }}#ratings" class="btn-secondary">{{ __('ad_rating.admin.limits') }}</a>@endif
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('ad_rating.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.ad_ratings.index', 'statuses' => __('ad_rating.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.ad_ratings.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ad_rating.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.ad_ratings.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($ratings->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('ad_rating.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('ad_rating.admin.ad') }}</th><th>{{ __('ad_rating.poster') }}</th><th>{{ __('ad_rating.admin.opinion') }}</th><th>{{ __('ad_rating.admin.day') }}</th><th>{{ __('ad_rating.admin.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($ratings as $rating)
                        <tr>
                            <td><a href="{{ route('admin.ad_ratings.show', $rating->id) }}" class="text-indigo-700 hover:underline">{{ $rating->subject }}</a><span class="block font-mono text-xs text-gray-500">{{ $rating->ad?->number }}</span></td>
                            <td>{{ $rating->poster?->name }}</td>
                            <td class="max-w-sm">@include('shop_reviews::partials.stars', ['stars' => $rating->stars])<span class="block break-words text-gray-700">{{ Illuminate\Support\Str::limit((string) $rating->body, 120) }}</span></td>
                            <td class="whitespace-nowrap">{{ $day($rating->written_at) }}</td>
                            <td>{{ $rating->isHidden() ? __('ad_rating.hidden_because', ['reason' => __('ad_rating.reasons.'.$rating->hidden_reason)]) : ($rating->report_state ? __('ad_rating.report_states.'.$rating->report_state).' ('.__('ad_rating.reasons.'.$rating->report_reason).')' : __('ad_rating.admin.shown')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $ratings->links() }}</div>
    @endif
</x-layouts.admin>
