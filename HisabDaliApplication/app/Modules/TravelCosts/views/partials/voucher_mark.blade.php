{{-- M44.05 On the page of a voucher: the group (or the cost) it belongs to. Needs $voucher. Added by hand (batch 28). --}}
@php
    $costOf = \App\Modules\TravelCosts\Models\TravelCost::query()->where('voucher_id', $voucher->id)->value('id') ?? \App\Modules\TravelCosts\Models\TravelCostBack::query()->where('voucher_id', $voucher->id)->value('cost_id');
    $costGroup = \App\Modules\TravelPackages\Models\TravelGroup::query()->where('operation_id', $voucher->operation_id)->first();
@endphp
@if ($costGroup)@allowed('service.travel.cost.view')<p class="mb-4 mt-2 text-sm"><a href="{{ $costOf ? route('panel.travel_costs.cost', $costOf) : route('panel.travel_costs.show', $costGroup) }}" class="underline">{{ __('travel_costs.mark', ['name' => $costGroup->label()]) }}</a></p>@endallowed @endif
