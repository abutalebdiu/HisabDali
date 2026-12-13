{{--
    M36.08 tabs between the quality page and the review queue (PG-D18). Added by hand. $current: quality | review.
    Each tab shows only with its permission.
--}}
@use('App\Modules\AiDrafts\Support\AiDraftKeys')
@php
    $tabs = [
        'quality' => ['admin.ai_quality.index', AiDraftKeys::QUALITY_VIEW],
        'review' => ['admin.ai_review.index', AiDraftKeys::REVIEW_UPDATE],
    ];
@endphp
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto text-sm" aria-label="{{ __('ai_quality.nav_label') }}">
    @foreach ($tabs as $tab => [$route, $key])
        @allowed($key)
            <a href="{{ route($route) }}" @if ($current === $tab) aria-current="page" @endif
               @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $current === $tab, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $current !== $tab])>
                {{ __('ai_quality.tabs.'.$tab) }}
            </a>
        @endallowed
    @endforeach
</nav>
