{{-- M85.02 A cycle in one line: about how many, day, kilos in the water. Needs $card (CycleCards). Added by hand (batch 47). --}}
@php use App\Support\Display; @endphp
<span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([__('fish_cycles.now.about', ['n' => Display::quantity(max(0, $card['heads']->alive))]), __('fish_cycles.now.day', ['n' => Display::quantity($card['day'])]), $card['water'] !== null ? __('fish_cycles.now.water').' '.__('fish_cycles.now.kg', ['n' => Display::quantity($card['water'])]) : null])) }}</span>
