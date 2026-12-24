{{-- M50.04, M51.03 The list and its report. Needs $at (index, report), $to, $t. Added by hand (batch 31). --}}
@if ($type === \App\Modules\CommunityWorks\Support\Works::BUILDING && $at === 'index')@includeIf('flat_costs::partials.nav', ['at' => 'works'])@endif
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ $t('title') }}">
    @foreach (['index', 'report'] as $key)
        <a href="{{ $to($key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $key === 'index' ? $t('list') : __('community_works.report.title') }}</a>
    @endforeach
</nav>
