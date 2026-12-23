{{-- M47.02 First: whose money. Needs $clients (id => name), $sums (id => currency => minor), $refund. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; $title = __('free_receipts.pick.'.($refund ? 'refund' : 'title')); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.receipts.index') }}" class="btn-link !px-0">← {{ __('free_receipts.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($clients === [])<p class="card text-gray-600">{{ __('free_receipts.pick.'.($refund ? 'none_refund' : 'none')) }} @unless ($refund)@allowed('service.freelance.project.view')<a href="{{ route('panel.free_clients.index') }}" class="underline">{{ __('free_invoices.pick.to_clients') }}</a>@endallowed @endunless</p>
    @else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($clients as $id => $name)<li><a href="{{ route($refund ? 'panel.free_invoices.refund' : 'panel.free_invoices.receipts.create', ['client' => $id]) }}" class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0">{{ $name }}</span>
            <span class="shrink-0 text-right text-sm tabular-nums text-gray-600">@foreach ($sums[$id] ?? [] as $currency => $minor)<span class="block">{{ __('free_receipts.pick.'.($refund ? 'ahead' : 'due'), ['amount' => Fx::showFull($minor, $currency)]) }}</span>@endforeach</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
