{{-- M71.02 One paper of measured wood. Needs $tally, $buy (address or null), $mayWrite. Added by hand (batch 42). --}}
@php use App\Support\Access\Access; use App\Support\Display; $seesNames = Access::allows('core.party.party.view') || $tally->party_id === null; $who = $seesNames ? ($tally->party?->name ?? $tally->from_words) : null; @endphp
<x-layouts.panel :title="__('furniture_goods.measure.paper.'.$tally->kind)">
    <a href="{{ route('panel.furniture_goods.measure') }}" class="btn-link !px-0">← {{ __('furniture_goods.measure.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('furniture_goods.measure.paper.'.$tally->kind) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($tally->day), $tally->item?->name, $who])) }}</p>
    <div class="card max-w-3xl overflow-x-auto !p-0">@include('furniture_goods::partials.tally', ['class' => 'table'])</div>
    @if ($tally->note)<p class="mt-2 max-w-3xl">{{ $tally->note }}</p>@endif
    <div class="mt-4 flex flex-wrap gap-2">
        @if ($buy)<a href="{{ $buy }}" class="btn-primary">{{ __('furniture_goods.measure.buy') }}</a>@endif
        <a href="{{ route('panel.furniture_goods.tally.print', $tally) }}" class="btn-secondary">{{ __('furniture_goods.measure.print') }}</a>
    </div>
    <p class="help mt-2 max-w-3xl">{{ __('furniture_goods.measure.buy_help') }} @if ($buy && $tally->item_id === null){{ __('furniture_goods.measure.buy_which', ['cft' => Display::quantity($tally->total_cft)]) }}@endif</p>
    <p class="help mt-2 max-w-3xl">{{ __('furniture_goods.measure.rule.'.$tally->kind) }} {{ __('furniture_goods.measure.source') }}</p>
    @if ($mayWrite)
        <form method="POST" action="{{ route('panel.furniture_goods.tally.destroy', $tally) }}" class="mt-6">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('furniture_goods.measure.remove') }}</button></form>
        <p class="help mt-1">{{ __('furniture_goods.measure.remove_help') }}</p>
    @endif
</x-layouts.panel>
