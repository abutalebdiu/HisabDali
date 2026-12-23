{{-- M40.03 On the page of a voucher: the sheet, the sharing or the owner it belongs to. Needs $voucher. Added by hand (batch 26). --}}
@php
    $busId = (string) $voucher->business_id;
    $busSheetId = $voucher->voucher_type === 'bus_day' ? $voucher->metaValue('bus_sheet_id') : null; $busShareId = $voucher->voucher_type === 'bus_share' ? $voucher->metaValue('bus_share_id') : null;
    $busSheet = $busSheetId ? \App\Modules\CityBus\Models\BusSheet::query()->withoutGlobalScope('business')->where('business_id', $busId)->with('asset')->find($busSheetId) : null;
    $busShare = $busShareId ? \App\Modules\CityBus\Models\BusShare::query()->withoutGlobalScope('business')->where('business_id', $busId)->with('asset')->find($busShareId) : null;
@endphp
@if ($busSheet)<p class="mb-4 text-sm">@allowed('transport.city_bus.sheet.view')<a href="{{ route('panel.bus_sheets.show', $busSheet) }}" class="btn-link !px-0">{{ __('city_bus.of_voucher', ['sheet' => $busSheet->auditLabel()]) }}</a>@else{{ __('city_bus.of_voucher', ['sheet' => $busSheet->auditLabel()]) }}@endallowed</p>@endif
@if ($busShare)<p class="mb-4 text-sm">@allowed('transport.city_bus.share.view')<a href="{{ route('panel.bus_shares.show', $busShare) }}" class="btn-link !px-0">{{ __('bus_shares.of_voucher', ['share' => $busShare->auditLabel()]) }}</a>@else{{ __('bus_shares.of_voucher', ['share' => $busShare->auditLabel()]) }}@endallowed</p>@endif
@if ($voucher->voucher_type === 'bus_owner_pay' && $voucher->party)<p class="mb-4 text-sm">@allowed('transport.city_bus.share.view')<a href="{{ route('panel.bus_owners.show', $voucher->party_id) }}" class="btn-link !px-0">{{ __('bus_shares.of_pay', ['name' => $voucher->party->name]) }}</a>@else{{ __('bus_shares.of_pay', ['name' => $voucher->party->name]) }}@endallowed</p>@endif
