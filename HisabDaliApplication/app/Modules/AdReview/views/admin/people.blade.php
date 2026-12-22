{{-- M80.08 People hidden, shut out or standing last, and finding somebody (/admin/ad_people). Needs $sanctions, $people, $search, $tab, $counts. Added by hand (batch 20). --}}
@php use App\Modules\AccountSecurity\Support\Mobile; use App\Support\Display; @endphp
<x-layouts.admin :title="__('ad_review.person.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'people'])
    <h1 class="text-xl font-semibold">{{ __('ad_review.person.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('ad_review.person.intro') }}</p>
    <form method="GET" action="{{ route('admin.ad_people.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ad_review.person.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.ad_people.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($people !== null)
        <section class="card mb-4 text-sm">
            <h2 class="font-semibold">{{ __('ad_review.person.found') }}</h2>
            @if ($people->isEmpty())<p class="mt-2 text-gray-600">{{ __('ad_review.person.found_none') }}</p>
            @else
                <ul class="mt-2 space-y-1">@foreach ($people as $person)<li><a href="{{ route('admin.ad_people.show', $person) }}" class="text-indigo-700 hover:underline">{{ $person->name }}</a> <span class="text-gray-600">{{ Display::digits(Mobile::masked($person->mobile)) }}</span></li>@endforeach</ul>
                <div class="mt-3">{{ $people->links() }}</div>
            @endif
        </section>
    @endif
    @include('sellers::partials.status_tabs', ['route' => 'admin.ad_people.index', 'statuses' => __('ad_review.person.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
    @if ($sanctions->isEmpty())
        <p class="card text-gray-600">{{ __('ad_review.person.empty') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 text-sm">
            @foreach ($sanctions as $sanction)
                <li class="py-3"><a href="{{ route('admin.ad_people.show', $sanction->user_id) }}" class="block font-semibold text-indigo-700 hover:underline">{{ $sanction->user?->name }}</a>@include('ad_review::partials.sanction')</li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $sanctions->links() }}</div>
    @endif
</x-layouts.admin>
