{{-- M85.03 Tick one or several ponds and say how it is shared. Needs $ponds (of Ponds::all), $ticked (list of ids). Added by hand (batch 47). --}}
@php
    use App\Support\Display;
    $options = $ponds->map(fn ($p) => implode(' · ', array_filter([$p->name, $p->area ? __('livestock.now.area', ['n' => Display::quantity($p->area)]) : null, $p->batch === null ? __('fish_daily.care.empty_note') : null])))->all();
@endphp
<x-form.checkboxes name="ponds" :label="__('fish_daily.fields.ponds')" :options="$options" :value="$ticked" required />
@if ($ponds->count() > 1)<x-form.select name="how" :label="__('fish_daily.fields.how')" :options="(array) __('fish_daily.hows')" :value="$ponds->every(fn ($p) => $p->area !== null) ? 'size' : 'alike'" :help="__('fish_daily.how_help')" />@endif
