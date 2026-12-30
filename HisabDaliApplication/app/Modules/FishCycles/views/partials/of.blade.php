{{-- M85.02 The average weight of one fish in plain words. Needs $kg. Added by hand (batch 47). --}}
{{ $kg >= 1 ? __('fish_cycles.now.kg', ['n' => \App\Support\Display::quantity(round($kg, 3))]) : __('fish_cycles.now.g', ['n' => \App\Support\Display::quantity(round($kg * 1000, $kg < 0.01 ? 2 : 0))]) }}
