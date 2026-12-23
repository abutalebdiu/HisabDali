{{-- M37.05 The same part again within a short time. Needs $repeats (Parts::repeats of one vehicle). Added by hand (batch 24). --}}
@php use App\Support\Display; @endphp
@foreach ($repeats as $r)<p class="text-sm text-amber-800">{{ __('vehicle_costs.repeat', ['part' => $r['name'], 'days' => Display::number($r['days']), 'times' => Display::number($r['times'])]) }}</p>@endforeach
