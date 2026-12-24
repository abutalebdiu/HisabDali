{{-- M50.04, M51.03 What came in for and was spent on each work between two days. Needs what WorkController::report() gives. Added by hand (batch 31). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('community_works::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['filters' => '', 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('community_works.report.note') }}</p>
</x-layouts.panel>
