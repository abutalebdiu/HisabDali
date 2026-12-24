{{-- M52.06 Income by the lines of IT-11GA (2023). Needs $year, $part, $content, $f, $own, $mine. Written by hand (batch 32). --}}
@php use App\Modules\HomeTax\Support\TaxForm; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('home_tax.parts.income')">
    @include('home_tax::partials.steps')
    @if ($f['ask'] !== 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('home_tax.ask_note', ['amount' => Money::signed($f['ask'])]) }}</p>@endif
    @if ($own !== null)
        <section class="card mb-4 text-sm" id="own">
            <h2 class="font-semibold">{{ __('home_tax.own.title') }}</h2>
            @if ($own === [])<p class="mt-1 text-gray-600">{{ __('home_tax.own.none') }}</p>@endif
            <ul class="divide-y divide-gray-100">@foreach ($own as $b)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $b['name'] }}<br><span class="text-xs text-gray-600">{{ __('home_tax.own.row', ['income' => Money::signed($b['income']), 'expense' => Money::signed($b['expense'])]) }}</span></span><span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($b['profit']) }}</span></li>@endforeach</ul>
            <p class="help">{{ __('home_tax.own.help') }}</p>
        </section>
    @elseif ($mine)
        <p class="mb-3"><a href="{{ route('panel.home_tax.edit', [$year, 'income', 'own' => 1]) }}" class="btn-link !px-0 text-sm">{{ __('home_tax.own.show') }}</a></p>
    @endif
    @include('home_tax::partials.lines_form', ['lines' => [...TaxForm::INCOME, 'exempt', 'gift']])
</x-layouts.panel>
