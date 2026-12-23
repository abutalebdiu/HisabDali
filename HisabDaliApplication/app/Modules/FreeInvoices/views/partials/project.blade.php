{{-- M47.02 On the page of a project: invoiced, received, still to come, the last invoices and the two buttons used most. Needs $project. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeInvoices\Models\FreeInvoice; use App\Modules\FreeInvoices\Support\Invoices; use App\Modules\Ledger\Support\Money;
    $sums = Invoices::figures($project); $id = (string) $project->getKey();
    $last = FreeInvoice::query()->withoutGlobalScope('business')->where('project_id', $id)->where('state', '!=', 'cancelled')->with(['party', 'project', 'voucher'])->orderByRaw("case when state = 'draft' then 0 else 1 end")->orderByDesc('issued_on')->orderByDesc('created_at')->limit(5)->get(); $stands = Invoices::standing($last);
@endphp
<section class="card" aria-labelledby="free-invoices-title">
    <div class="mb-3 flex items-center justify-between gap-3"><h2 id="free-invoices-title" class="font-semibold">{{ __('free_invoices.title') }}</h2><a href="{{ route('panel.free_invoices.index', ['project' => $id]) }}" class="btn-link !px-0 text-sm">{{ __('free_invoices.show.all') }}</a></div>
    <dl class="grid grid-cols-3 gap-3 text-sm">@foreach (['invoiced', 'received', 'due', 'advance'] as $key)@if ($key !== 'advance' || $sums['advance'] !== 0)<div><dt class="text-xs text-gray-600">{{ __('free_invoices.figures.'.$key) }}</dt><dd @class(['font-semibold tabular-nums', 'text-amber-800' => $key === 'due' && $sums['due'] > 0])>{{ Money::signed($sums[$key]) }}</dd></div>@endif @endforeach</dl>
    <p class="mt-1 text-xs text-gray-600">{{ __('free_invoices.figures_help') }}</p>
    @if ($last->isNotEmpty())<ul class="-mx-4 mt-2 divide-y divide-gray-100 border-t border-gray-100">@foreach ($last as $invoice)@include('free_invoices::partials.row', ['stand' => $stands[(string) $invoice->getKey()], 'withClient' => false])@endforeach</ul>@endif
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($project->isOpen())@allowed('service.freelance.invoice.create')<a href="{{ route('panel.free_invoices.create', ['project' => $id]) }}" class="btn-secondary">+ {{ __('free_invoices.new') }}</a>@endallowed @endif
        @allowed('service.freelance.money.receive')<a href="{{ route('panel.free_invoices.receipts.create', ['project' => $id]) }}" class="btn-secondary">{{ __('free_invoices.take_money') }}</a>@endallowed
    </div>
</section>
