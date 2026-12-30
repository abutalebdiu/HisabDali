{{-- M84.04 The names of who does one line of labour, without a form. Needs $line (GarageJobLine). Added by hand (batch 47). --}}
@php $hOne = \App\Modules\GarageMechanics\Support\Hands::of([(string) $line->getKey()])[(string) $line->getKey()] ?? []; @endphp
@if ($hOne !== [])<p class="text-sm text-gray-600">{{ __('garage_commission.fields.mechanic_id') }}: {{ \App\Modules\GarageMechanics\Support\Hands::words($hOne) }}</p>@endif
