{{-- M47.02 On the page of a client: open invoices the member may see, money paid ahead, and the two buttons used most. Needs $party. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeInvoices\Support\InvoiceList; use App\Modules\FreeInvoices\Support\Invoices; use App\Modules\FreeProjects\Support\Fx; use App\Support\Access\CurrentBusiness;
    $id = (string) $party->getKey(); $business = CurrentBusiness::get(); $open = InvoiceList::due($business, $id); $stands = Invoices::standing($open); $ahead = InvoiceList::lots($business, $id)->groupBy('currency')->map(fn ($of) => (int) $of->sum('left_minor'));
@endphp
<section class="card" aria-labelledby="free-client-title">
    <div class="mb-2 flex items-center justify-between gap-3"><h2 id="free-client-title" class="font-semibold">{{ __('free_invoices.title') }}</h2><a href="{{ route('panel.free_invoices.index', ['client' => $id]) }}" class="btn-link !px-0 text-sm">{{ __('free_invoices.show.all') }}</a></div>
    @foreach ($ahead as $currency => $minor)<p class="text-sm text-gray-700">{{ __('free_invoices.one.advance', ['amount' => Fx::showFull($minor, $currency)]) }}</p>@endforeach
    @if ($open->isNotEmpty())<ul class="-mx-4 divide-y divide-gray-100">@foreach ($open as $invoice)@include('free_invoices::partials.row', ['stand' => $stands[(string) $invoice->getKey()], 'withClient' => false])@endforeach</ul>@endif
    <div class="mt-3 flex flex-wrap gap-2">
        @allowed('service.freelance.invoice.create')<a href="{{ route('panel.free_invoices.create', ['client' => $id]) }}" class="btn-secondary">+ {{ __('free_invoices.new') }}</a>@endallowed
        @allowed('service.freelance.money.receive')<a href="{{ route('panel.free_invoices.receipts.create', ['client' => $id]) }}" class="btn-secondary">{{ __('free_invoices.take_money') }}</a>@endallowed
    </div>
</section>
