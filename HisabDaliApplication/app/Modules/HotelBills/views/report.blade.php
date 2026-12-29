{{-- M69.04 Bills of guests by month (/panel/hotel_bills/report). Needs what HotelBillController::report gives. Added by hand (batch 41). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('hotel_bills.report.title')">
    <a href="{{ route('panel.hotel_bills.index') }}" class="btn-link !px-0">← {{ __('hotel_bills.title') }}</a>
    @include('reports::partials.frame', ['keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('hotel_bills.report.help') }} @if ($off > 0){{ __('hotel_bills.report.off', ['n' => Display::number($off)]) }}@endif</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
