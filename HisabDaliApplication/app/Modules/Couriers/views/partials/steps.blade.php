{{-- M19.04 The way of a parcel, the first step first; for the buyer without who wrote it. Needs $parcel with steps, $side (seller, buyer). Added by hand (batch 17). --}}
@php use App\Support\Display; $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<ol class="space-y-2 border-l-2 border-sky-600 pl-4 text-sm">
    @foreach ($side === 'buyer' ? $parcel->steps->whereNotIn('state', ['asked', 'booked', 'cancelled']) : $parcel->steps as $step)
        <li><span class="font-medium">{{ __('parcel.states.'.$step->state) }}</span>@if ($step->words)<span class="block break-words text-gray-700">{{ $step->words }}</span>@endif
            <span class="block text-xs text-gray-500">{{ $time($step->happened_at) }}@if ($side === 'seller') · {{ $step->user?->name ?? __('parcel.sides.'.$step->side) }}@if ($step->their_state) · <span class="font-mono">{{ $step->their_state }}</span>@endif @endif</span></li>
    @endforeach
</ol>
