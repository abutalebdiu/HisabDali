{{-- M44.03 Bookings by group, and money expected by month, as they stand today. Needs what BookingReportController::report gives. Added by hand (batch 27). --}}
@php $en = app()->getLocale() === 'en'; $groups = $key === \App\Modules\TravelBookings\Support\DueList::REPORT_GROUPS; @endphp
<x-layouts.panel :title="$en ? $entry['label_en'] : $entry['label_bn']">
    <div class="mb-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $en ? $entry['label_en'] : $entry['label_bn'] }}</h1><p class="text-sm text-gray-600">{{ $en ? $entry['description_en'] : $entry['description_bn'] }}</p></div>
        @if ($formats !== [])<div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('reports.export.title') }}">@foreach ($formats as $f)<a href="{{ request()->url().'?'.http_build_query(array_filter(['past' => $past ? 1 : null, 'export' => $f])) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>{{ __('reports.export.formats.'.$f) }}</a>@endforeach</div>@endif
    </div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    <div class="mt-3">@include('travel_bookings::partials.nav', ['at' => $groups ? 'groups' : 'months'])</div>
    @if ($groups)<p class="mb-3 text-sm"><a href="{{ route('panel.travel_bookings.report.groups', $past ? [] : ['past' => 1]) }}" class="btn-link !px-0">{{ __($past ? 'travel_bookings.only_now' : 'travel_bookings.with_past') }}</a></p>@endif
    @include('reports::partials.table', ['money' => true])
    <p class="text-xs text-gray-500">{{ __($groups ? 'travel_bookings.help.report_groups' : 'travel_bookings.help.report_months') }}</p>
</x-layouts.panel>
