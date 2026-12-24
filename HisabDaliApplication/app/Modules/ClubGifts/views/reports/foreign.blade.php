{{-- M51.02 Money and goods from abroad, for the yearly accounts to the Bureau. Private. Needs what ClubGiftReportController::foreign() gives. Added by hand (batch 31). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('club_gifts::partials.nav', ['at' => 'foreign'])
    <p class="mb-3 text-sm text-gray-700">{{ __('club_foreign.report_help') }}</p>
    @include('reports::partials.frame', ['filters' => null, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('club_foreign.report_note') }}</p>
</x-layouts.panel>
