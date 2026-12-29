{{-- M75.03 How many days of a month. Needs $count. Added by hand (batch 44). --}}
@php use App\Support\Display; @endphp
@foreach (['planned' => 'planned', 'taught' => 'held', 'not_taught' => 'missed', 'extras' => 'extra', 'open' => 'open'] as $word => $k)<div class="flex justify-between gap-3 py-1"><dt>{{ __('edu_days.tutor.'.$word) }}</dt><dd class="font-medium">{{ Display::number($count[$k]) }}</dd></div>@endforeach
