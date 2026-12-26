{{-- M62.04 Pieces a tailor has in his hands; no name of a customer. Needs $hand, $link (may a piece be divided?). Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<section class="card max-w-3xl"><h2 class="font-semibold">{{ __('tailor_wages.figures.hand') }}</h2>
    @if ($hand->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('tailor_wages.hand_none') }}</p>@endif
    <ul class="divide-y divide-gray-100 text-sm">@foreach ($hand->take(50) as $p)<li class="flex justify-between gap-3 py-1.5"><span><span class="font-medium tabular-nums">{{ $p->tagText() }}</span> {{ $p->line?->garment?->label() ?? $p->line?->name }} · {{ __('tailor_work.at.'.$p->step) }}@if ($p->order->urgent) · <span class="text-rose-700">{{ __('tailor_orders.urgent') }}</span>@endif @if ($link) · <a href="{{ route('panel.tailor_wages.piece', $p) }}" class="underline decoration-gray-300">{{ __('tailor_wages.buttons.divide') }}</a>@endif</span><span class="shrink-0 text-gray-600">{{ __('tailor_orders.due_day', ['day' => Display::date($p->order->due_on)]) }}</span></li>@endforeach</ul>
    @if ($hand->count() > 50)<p class="help">{{ __('tailor_wages.more', ['n' => Display::number($hand->count() - 50)]) }}</p>@endif
</section>
