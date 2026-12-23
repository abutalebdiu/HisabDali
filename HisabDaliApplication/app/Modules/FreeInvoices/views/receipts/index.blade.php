{{-- M47.02 Money of clients (/panel/free_invoices/receipts?client=…&missing=1). Needs $receipts, $client, $missing. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Support\Display; $keep = array_filter(['client' => $client?->getKey()]); @endphp
<x-layouts.panel :title="__('free_receipts.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_receipts.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_receipts.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            @allowed('service.freelance.money.manage')<a href="{{ route('panel.free_invoices.refund', $keep) }}" class="btn-secondary">{{ __('free_receipts.refund.button') }}</a>@endallowed
            @allowed('service.freelance.money.receive')<a href="{{ route('panel.free_invoices.receipts.create', $keep) }}" class="btn-primary">{{ __('free_invoices.take_money') }}</a>@endallowed
        </div>
    </div>
    @include('free_invoices::partials.nav', ['at' => 'receipts'])
    @if ($client)<p class="mb-3 text-sm">{{ $client->name }} <a href="{{ route('panel.free_invoices.receipts.index') }}" class="underline">{{ __('free_invoices.all_clients') }}</a></p>@endif
    <p class="mb-3 text-sm"><a href="{{ route('panel.free_invoices.receipts.index', $keep + ($missing ? [] : ['missing' => 1])) }}" class="underline">{{ __($missing ? 'free_invoices.show.all' : 'free_receipts.only_missing') }}</a></p>
    @if ($receipts->isEmpty())<p class="card text-gray-600">{{ __('free_receipts.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($receipts as $receipt)
            <li><a href="{{ route('panel.free_invoices.receipts.show', $receipt) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => ! $receipt->stands()])>
                <span class="min-w-0"><span class="font-medium">{{ $receipt->party?->name }}</span><span class="block text-xs text-gray-600">{{ Display::date($receipt->day) }} · {{ $receipt->kindLabel() }}</span>
                    @if ($receipt->stands() && $receipt->kind === 'payment' && $receipt->isForeign() && $receipt->account_id && ! $receipt->certificate_got_at)<span class="block text-xs text-amber-800">{{ __('free_receipts.no_paper') }}</span>@endif</span>
                <span class="shrink-0 text-right text-sm"><span @class(['block font-semibold tabular-nums', 'line-through' => ! $receipt->stands()])>{{ Fx::showFull($receipt->minor, $receipt->currency) }}</span>@unless ($receipt->stands())<span class="text-xs">{{ __('free_receipts.reversed') }}</span>@endunless</span></a></li>
        @endforeach</ul>
        <div class="mt-3">{{ $receipts->links() }}</div>
    @endif
</x-layouts.panel>
