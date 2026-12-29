{{-- M77.03 The account of one referring doctor (/panel/diag_referrers/{doctor}/statement). Needs what ReferralController::statement gives. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('diag_referrers.statement.title').' · '.$diagReferrer->name">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.diag_referrers.show', $diagReferrer) }}" class="btn-link !px-0">← {{ $diagReferrer->name }}</a></p>
    @include('reports::partials.frame', ['keep' => []])
    <h2 class="mb-2 text-lg font-semibold">{{ $diagReferrer->name }}</h2>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('diag_referrers.statement.help') }}</p>
    @if ($statement['rows'] === [])<p class="mb-2 text-sm text-gray-600">{{ __('diag_referrers.statement.none') }}</p>@endif
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
