{{-- M47.02 What clients owe, by client and age (/panel/free_invoices/dues?late=1). Needs what FreeInvoiceController::dues() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeInvoices\Support\InvoiceReports; use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $take = Access::allows('service.freelance.money.receive'); @endphp
<x-layouts.panel :title="__('free_invoices.dues.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_invoices.dues.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_invoices.dues.help') }}</p></div>@include('free_invoices::partials.formats')</div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('free_invoices::partials.nav', ['at' => 'dues'])
    <p class="mb-3 flex gap-2 text-sm">@foreach ([false, true] as $only)<a href="{{ route('panel.free_invoices.dues', $only ? ['late' => 1] : []) }}" @if ($late === $only) aria-current="true" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $late === $only, 'border-gray-200 bg-white text-gray-700' => $late !== $only])>{{ __('free_invoices.dues.'.($only ? 'late_only' : 'all')) }}</a>@endforeach</p>
    @if ($clients === [])<p class="card text-gray-600">{{ __('free_invoices.dues.none') }}</p>
    @else
        <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3"><div><dt class="text-gray-600">{{ __('free_invoices.dues.total') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</dd></div>
            @foreach ($buckets as $bucket => $sum)<div><dt class="text-gray-600">{{ __('free_invoices.buckets.'.$bucket) }}</dt><dd @class(['tabular-nums', 'text-amber-800' => $bucket !== 'not_due' && $sum > 0])>{{ Money::show($sum) }}</dd></div>@endforeach</dl>
        @foreach ($clients as $of)
            <section class="card mb-3 !p-0"><h2 class="flex items-start justify-between gap-3 px-4 pt-3 font-semibold"><span>{{ $of['name'] }}</span><span class="text-right tabular-nums">@foreach ($of['sums'] as $currency => $minor)<span class="block">{{ Fx::showFull($minor, $currency) }}</span>@endforeach</span></h2>
                @isset($less[$of['party']])<p class="px-4 pt-1 text-sm text-amber-800">{{ __('free_invoices.dues.less', ['client' => $of['name'], 'amount' => Money::show($less[$of['party']])]) }}</p>@endisset
                <ul class="divide-y divide-gray-100">@foreach ($of['rows'] as $row)
                    @php $days = InvoiceReports::late($row); @endphp
                    <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><a href="{{ route('panel.free_invoices.show', $row) }}" class="min-w-0 hover:underline">{{ Display::digits((string) $row->number()) }}@if ($row->project), {{ $row->project->name }}@endif<span @class(['block text-xs', 'text-gray-600' => $days <= 0, 'text-amber-800' => $days > 0])>{{ $days > 0 ? __('free_invoices.dues.days', ['n' => Display::number($days)]) : __('free_invoices.dues.not_yet', ['day' => Display::date($row->due_on)]) }}</span></a>
                        <span class="shrink-0 text-right"><span class="block font-medium tabular-nums">{{ Fx::show($row->due_minor, $row->currency) }}</span>@if ($row->isForeign())<span class="block text-xs text-gray-600">{{ __('free_invoices.in_books', ['amount' => Money::show($row->due_paisa)]) }}</span>@endif @if ($take)<a href="{{ route('panel.free_invoices.receipts.create', ['invoice' => $row->getKey()]) }}" class="text-xs text-emerald-800 underline">{{ __('free_invoices.take_money') }}</a>@endif</span></li>
                @endforeach</ul>
                <details class="border-t border-gray-100 px-4 py-3 print:hidden"><summary class="cursor-pointer text-sm text-emerald-800">{{ __('free_invoices.dues.remind') }}</summary><p class="help mb-2">{{ __('free_invoices.one.text_help') }}</p>@include('free_invoices::partials.copy_text', ['text' => $texts[$of['party']], 'id' => 'remind_'.$loop->index, 'label' => __('free_invoices.dues.remind')])</details>
            </section>
        @endforeach
    @endif
</x-layouts.panel>
