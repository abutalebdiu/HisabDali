{{-- M33.04 One time somebody had an asset. Needs $row, $of ('person': show the asset, 'asset': show the person). Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Holders; use App\Modules\AssetCare\Support\Words; @endphp
<li class="py-2.5 text-sm">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            @if ($of === 'asset')<a href="{{ route('panel.asset_holders.person', $row->personKey()) }}" class="font-medium hover:underline">{{ $row->personName() }}</a>@else<a href="{{ route('panel.asset_holders.asset', $row->asset_id) }}" class="font-medium hover:underline">{{ $row->asset->label() }}</a>@endif
            <span class="block text-xs text-gray-600">{{ $row->isOpen() ? __('asset_care.holders.'.($row->from_at->isFuture() ? 'from_later' : 'since'), ['time' => Holders::time($row->from_at)]) : __('asset_care.holders.span', ['from' => Holders::time($row->from_at), 'to' => Holders::time($row->to_at)]) }}@if ($row->ended_by) · {{ __('asset_care.ended.'.$row->ended_by) }}@endif</span>
            <span class="block text-xs text-gray-500">{{ implode(' · ', array_filter([
                $row->state_given || $row->state_back ? implode(' → ', array_filter([$row->state_given ? __('asset_care.asset_states.'.$row->state_given) : null, $row->state_back ? __('asset_care.asset_states.'.$row->state_back) : null])) : null,
                $row->run_kind && ($row->value_given !== null || $row->value_back !== null) ? implode(' → ', array_filter([$row->value_given !== null ? Words::run($row->value_given, $row->run_kind) : null, $row->value_back !== null ? Words::run($row->value_back, $row->run_kind) : null])) : null,
                $row->giver?->name,
            ])) }}</span>
            @if ($row->note_given)<span class="block text-xs text-gray-600">{{ __('asset_care.holders.given_note', ['note' => $row->note_given]) }}</span>@endif
            @if ($row->note_back)<span class="block text-xs text-gray-600">{{ __('asset_care.holders.back_note', ['note' => $row->note_back]) }}</span>@endif
        </div>
        <a href="{{ route('panel.asset_holders.paper', $row) }}" class="btn-link shrink-0 !px-0">{{ __('asset_care.holders.slip') }}</a>
    </div>
</li>
