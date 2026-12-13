{{-- M06.01 Season plan: one plot × season cell. Written by hand. --}}
@forelse ($list as $c)
    <a href="{{ route('panel.crop_cycles.show', $c) }}" class="block hover:underline">
        <span class="font-medium text-emerald-700">{{ $c->crop?->label() }}@if ($c->variety) · {{ $c->variety->label() }}@endif</span>
        <span class="text-xs text-gray-500">{{ \App\Modules\Operations\Support\StatusFlow::label('crop_cycle', $c->status) }}</span>
    </a>
@empty
    <span class="text-xs text-gray-400">{{ __('crop_cycles.msg.season_cell_empty') }}</span>
    @if ($canCreate)
        <a href="{{ route('panel.crop_cycles.create', array_filter(['asset_id' => $plotId, 'season_key' => $s, 'planned_start_on' => $startFor($s)])) }}" class="btn-link text-xs block">+ {{ __('crop_cycles.new') }}</a>
    @endif
@endforelse
