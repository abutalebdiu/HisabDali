{{-- M47.02 Invoices (/panel/free_invoices?show=…&client=…&project=…&q=…). Needs what FreeInvoiceController::index() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeInvoices\Support\InvoiceList; use App\Modules\Ledger\Support\Money; $keep = array_filter(['client' => $client?->getKey(), 'project' => $project?->getKey(), 'q' => $q]); @endphp
<x-layouts.panel :title="__('free_invoices.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_invoices.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_invoices.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            @allowed('service.freelance.money.receive')<a href="{{ route('panel.free_invoices.receipts.create', array_filter(['client' => $client?->getKey(), 'project' => $project?->getKey()])) }}" class="btn-secondary">{{ __('free_invoices.take_money') }}</a>@endallowed
            @allowed('service.freelance.invoice.create')<a href="{{ route('panel.free_invoices.create', array_filter(['client' => $client?->getKey(), 'project' => $project?->getKey()])) }}" class="btn-primary">+ {{ __('free_invoices.new') }}</a>@endallowed
        </div>
    </div>
    @include('free_invoices::partials.nav', ['at' => 'invoices'])
    @if ($keep === [])
        <dl class="card mb-4 grid grid-cols-3 gap-3 text-sm">
            <div><dt class="text-gray-600">{{ __('free_invoices.figures.due') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($sums['due']) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('free_invoices.show.late') }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $sums['late'] > 0])>{{ Money::show($sums['late']) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('free_invoices.figures.advance') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($sums['advance']) }}</dd></div>
        </dl>
    @else
        <p class="mb-3 text-sm">{{ collect([$client?->name, $project?->name])->filter()->implode(' · ') }} <a href="{{ route('panel.free_invoices.index') }}" class="underline">{{ __('free_invoices.show.all') }}</a></p>
    @endif
    <form method="GET" action="{{ route('panel.free_invoices.index') }}" class="mb-3 flex gap-2" role="search">
        @foreach (['show' => $show, 'client' => $client?->getKey(), 'project' => $project?->getKey()] as $name => $value)@if ($value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
        <input type="search" name="q" value="{{ $q }}" class="input min-w-0 flex-1 sm:max-w-md" placeholder="{{ __('free_invoices.search') }}" aria-label="{{ __('free_invoices.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    <div class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" role="group">
        @foreach (['', ...InvoiceList::SHOW] as $one)<a href="{{ route('panel.free_invoices.index', $keep + array_filter(['show' => $one])) }}" @if ((string) $show === $one) aria-current="true" @endif @class(['shrink-0 rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $show === $one, 'border-gray-200 bg-white text-gray-700' => (string) $show !== $one])>{{ __('free_invoices.show.'.($one ?: 'all')) }}</a>@endforeach
    </div>
    @if ($invoices->isEmpty())<p class="card text-gray-600">{{ __($show || $keep !== [] ? 'free_invoices.none_here' : 'free_invoices.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($invoices as $invoice)@include('free_invoices::partials.row', ['stand' => $stand[(string) $invoice->getKey()], 'withClient' => true])@endforeach</ul>
        <div class="mt-3">{{ $invoices->links() }}</div>
    @endif
</x-layouts.panel>
