{{-- M49.05 What was given of shared profit, newest first, with receipts and taking back. Needs $rows, $mayUndo. Added by hand (batch 31). --}}
@php use App\Modules\CoopProfit\Support\Payouts; use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_profit.given.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-1 text-sm"><a href="{{ route('panel.coop_profit.index') }}" class="btn-link !px-0">← {{ __('coop_profit.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $v)
        <li class="px-4 py-3"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block text-base font-medium">{{ $v->party?->name ?? $w('fund') }}</span><span class="block text-gray-600">{{ Display::date($v->voucher_date) }} · {{ Payouts::way($v) }} · <a href="{{ route('panel.coop_profit.receipt', $v) }}" class="underline">{{ $w('receipt') }} {{ $v->number }}</a></span>
            @if (! $v->isPosted())<span class="block text-red-700">{{ $w('undone', ['why' => $v->reversal_reason]) }}</span>@endif</span><strong @class(['shrink-0 tabular-nums', 'text-gray-400 line-through' => ! $v->isPosted()])>{{ Money::show((int) $v->total_paisa) }}</strong></div>
            @if ($mayUndo && $v->isPosted())@include('coop_profit::partials.undo', ['action' => route('panel.coop_profit.given.undo', $v), 'title' => $w('undo'), 'id' => (string) $v->getKey()])@endif</li>
    @endforeach</ul><div class="mt-3">{{ $rows->links() }}</div>@endif
</x-layouts.panel>
