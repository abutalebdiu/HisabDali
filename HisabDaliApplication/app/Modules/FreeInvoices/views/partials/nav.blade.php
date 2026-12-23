{{-- M47.02 The pages of invoices and clients' money. Needs $at (invoices, receipts, dues, report, settings). Added by hand (batch 29). --}}
@php
    use App\Support\Access\Access;
    $links = ['invoices' => 'panel.free_invoices.index', 'receipts' => 'panel.free_invoices.receipts.index', 'dues' => 'panel.free_invoices.dues', 'report' => 'panel.free_invoices.report'] + (Access::allows('service.freelance.money.manage') ? ['settings' => 'panel.free_invoices.settings'] : []);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 text-sm print:hidden" aria-label="{{ __('free_invoices.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['shrink-0 rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('free_invoices.nav.'.$key) }}</a>
    @endforeach
</nav>
