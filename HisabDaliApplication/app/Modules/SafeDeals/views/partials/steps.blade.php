{{-- M80.18 Every step of a deal with its day. Needs $deal (with steps). Added by hand (batch 48). --}}
@php use App\Support\Display; @endphp
<ol class="space-y-1.5">
    @foreach ($deal->steps as $step)<li class="flex gap-3"><span class="w-32 shrink-0 text-gray-500">{{ Display::digits($step->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span><span class="min-w-0">{{ __('safe_deals.steps.'.$step->what) }}@if (in_array($step->side, ['buyer', 'seller'], true)) <span class="text-gray-500">({{ __('safe_deals.sides.'.$step->side) }})</span>@endif</span></li>@endforeach
</ol>
