{{-- M48.01 From when until when, and how long still. Needs $committee, $today. Added by hand (batch 29). --}}
@php use App\Support\Display; $c = $committee; $left = $c->daysLeft($today); @endphp
@if ($c->isOpen()){{ __('committees.days.from', ['from' => Display::date($c->from_on)]) }}@if ($c->until_on) · {{ __('committees.days.plan', ['date' => Display::date($c->until_on)]) }}@if ($left === 0) · <strong class="text-amber-800">{{ __('committees.days.today') }}</strong>@elseif ($left > 0 && $left <= 60) · <strong class="text-amber-800">{{ __('committees.days.left', ['n' => Display::number($left)]) }}</strong>@endif @endif
@else{{ __('committees.days.both', ['from' => Display::date($c->from_on), 'until' => Display::date($c->ended_on)]) }}@endif
