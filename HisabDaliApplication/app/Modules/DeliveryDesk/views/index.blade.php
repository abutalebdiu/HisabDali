{{-- M24.09 Every way goods went (/admin/delivery_desk). Needs $from, $to, $district, $ways, $districts. Added by hand (batch 17). --}}
@php use App\Modules\DeliveryDesk\Support\DeskFigures; use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog; @endphp
<x-layouts.admin :title="__('delivery_desk.title')">
    @include('delivery_desk::_top', ['active' => 'index'])
    @if ($ways->isEmpty())
        <p class="card text-gray-600">{{ __('delivery_desk.empty') }}</p>
    @else
        @include('delivery_desk::_table', ['rows' => $ways, 'head' => __('delivery_desk.columns.way'), 'label' => fn ($r) => __('seller_order.carriers.'.$r->kind)])
        @if ($districts->isNotEmpty())
            <h2 class="mt-6 mb-2 font-semibold">{{ __('delivery_desk.by_district') }}</h2>
            @include('delivery_desk::_table', ['rows' => $districts, 'head' => __('delivery_desk.district'), 'label' => fn ($r) => ($d = Locations::district($r->district)) ? SampleCatalog::t($d) : '—'])
        @endif
    @endif
</x-layouts.admin>
