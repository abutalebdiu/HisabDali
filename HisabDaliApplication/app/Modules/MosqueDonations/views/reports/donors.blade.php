{{-- M48.02 Given by whom. Private. Needs what DonationReportController::donors() gives. Added by hand (batch 30). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('mosque_donations::partials.nav', ['at' => 'donors'])
    <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('mosque_donations.report.private') }}</p>
    @include('reports::partials.frame', ['filters' => null, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    @if (collect($donors)->whereNotNull('party')->isNotEmpty())
        <section class="card mt-4 max-w-3xl"><h2 class="font-semibold">{{ __('mosque_donations.report.paper') }}</h2><ul class="mt-2 grid gap-1 text-sm sm:grid-cols-2">@foreach ($donors as $row)@if ($row['party'])<li><a href="{{ route('panel.mosque_donations.statement', [$row['party'], 'year' => $period->to->format('Y')]) }}" target="_blank" rel="noopener" class="underline">{{ $row['party']->name }}</a></li>@endif @endforeach</ul></section>
    @endif
    <p class="help mt-3">{{ __('mosque_donations.report.note') }}</p>
</x-layouts.panel>
