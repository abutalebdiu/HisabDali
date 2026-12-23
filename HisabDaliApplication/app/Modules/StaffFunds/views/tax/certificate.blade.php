{{-- M79.10 Certificate of the tax kept from a salary, on paper (A4), Bangla or English. Needs $employee, $business, $year, $rows, $lang, $layout, $card, $whole, $challans. Added by hand (batch 26). --}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffFunds\Support\TaxYears; use App\Modules\Payroll\Models\PayRun;
    $t = fn (string $k, array $v = []) => __('salary_tax.certificate.'.$k, $v, $lang); $money = fn (int $p) => PrintLayout::money($layout, $p); $num = fn ($v) => PrintLayout::num($layout, (string) $v);
    $link = fn (array $more) => route('panel.staff_funds.tax.certificate', [$employee] + $more + array_filter(['year' => $year, 'lang' => $lang, 'tin' => $whole ? 1 : null]));
    $next = TaxYears::of(((int) substr($year, 0, 4) + 1).'-07');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>@include('hr::attendance._paper', ['title' => $t('title').' · '.$employee->displayName(), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 text-sm print:p-0">
        <div class="mb-4 flex flex-wrap items-center gap-3 print:hidden"><a href="{{ route('panel.staff_funds.tax.show', $employee) }}" class="btn-link !px-0">← {{ $t('back') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ $t('print') }}</button><a href="{{ $link(['lang' => $lang === 'bn' ? 'en' : 'bn']) }}" class="btn-secondary">{{ $t('other_lang') }}</a>@if ($card?->tin_last4 && ! $whole)<a href="{{ $link(['tin' => 1]) }}" class="btn-link">{{ $t('whole_tin') }}</a>@endif</div>
        <header class="mb-6 border-b border-gray-300 pb-3"><p class="text-lg font-semibold">{{ $layout['business_name'] }}</p>@if ($layout['address'] !== '')<p>{{ $layout['address'] }}</p>@endif @if ($layout['phone'] !== '')<p>{{ $num($layout['phone']) }}</p>@endif</header>
        <h1 class="mb-4 text-center text-lg font-semibold">{{ $t('title') }}</h1>
        <p class="mb-2">{{ $t('body', ['business' => $layout['business_name'], 'name' => $employee->displayName(), 'number' => $num($employee->number), 'year' => $num($year)]) }}</p>
        <p class="mb-4">{{ $t('assessment') }}: {{ $num($next) }}@if ($card?->tin_last4) · {{ $t('tin') }}: {{ $num($whole ? $card->tin : '••••'.$card->tin_last4) }}@endif @if ($employee->post) · {{ $employee->post->name }}@endif</p>
        @if ($rows->isEmpty())<p>{{ $t('none') }}</p>@else
            <table class="table"><thead><tr><th>{{ $t('month') }}</th><th class="text-right">{{ $t('pay') }}</th><th class="text-right">{{ $t('tax') }}</th><th>{{ $t('challan') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)<tr><td>{{ PayRun::monthIn($row->month, $lang) }}</td><td class="whitespace-nowrap text-right">{{ $money($row->pay_paisa) }}</td><td class="whitespace-nowrap text-right">{{ $money($row->tax_paisa) }}</td><td>@if ($row->tax_paisa === 0)—@else @forelse ($challans[$row->month] ?? [] as $ch)<span class="block">{{ $ch->challan_no }}, {{ PrintLayout::date($layout, $ch->challan_on) }}</span>@empty{{ $t('waiting') }}@endforelse @endif</td></tr>@endforeach</tbody>
                <tfoot><tr class="font-semibold"><td>{{ $t('total') }}</td><td class="whitespace-nowrap text-right">{{ $money((int) $rows->sum('pay_paisa')) }}</td><td class="whitespace-nowrap text-right">{{ $money((int) $rows->sum('tax_paisa')) }}</td><td></td></tr></tfoot></table>
            <p class="mt-2 text-xs text-gray-600">{{ $t('note') }}</p>
        @endif
        <p class="mt-16 inline-block border-t border-gray-500 pt-1">{{ $t('sign') }}</p>
    </main>
</body>
</html>
