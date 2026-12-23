{{-- M47.02 One invoice in a list. Needs $invoice, $stand (one of Invoices::standing()), $withClient. Added by hand (batch 29). --}}
@php use App\Modules\FreeInvoices\Support\Invoices; use App\Modules\FreeProjects\Support\Fx; use App\Support\Display; $status = Invoices::status($invoice, $stand); @endphp
<li><a href="{{ route('panel.free_invoices.show', $invoice) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="font-medium">{{ $withClient ? $invoice->party?->name : ($invoice->project?->name ?? $invoice->label()) }}</span>
        @if ($withClient && $invoice->project)<span class="block text-sm text-gray-700">{{ $invoice->project->name }}</span>@endif
        <span class="block text-xs text-gray-600">@if ($invoice->issued_on){{ Display::digits((string) $invoice->number()) }} · {{ Display::date($invoice->issued_on) }}@else{{ Display::date($invoice->created_at) }}@endif</span></span>
    <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Fx::showFull($invoice->total_minor, $invoice->currency) }}</span><span class="mt-1 block">@include('free_invoices::partials.status')</span>
        @if ($stand['due_minor'] > 0)<span class="mt-1 block text-xs text-gray-600">@if ($stand['paid_minor'] > 0){{ __('free_invoices.due_of', ['amount' => Fx::show($stand['due_minor'], $invoice->currency)]) }} · @endif{{ __('free_invoices.due_on', ['day' => Display::date($invoice->due_on)]) }}</span>@endif</span>
</a></li>
