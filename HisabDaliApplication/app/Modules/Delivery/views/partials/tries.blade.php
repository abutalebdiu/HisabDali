{{-- M19.02 The times the goods could not be given. Needs $tries. Added by hand (batch 14). --}}
@php use App\Support\Display; @endphp
<ol class="space-y-2">
    @foreach ($tries as $try)
        <li><span class="font-medium">{{ __('delivery.try.reasons.'.$try->reason) }}</span>@if ($try->note): {{ $try->note }}@endif
            <span class="block text-xs text-gray-500">{{ Display::digits($try->tried_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}@if ($try->next_on) · {{ __('delivery.try.again_on', ['day' => Display::digits($try->next_on->format('d-m-Y'))]) }}@endif</span></li>
    @endforeach
</ol>
