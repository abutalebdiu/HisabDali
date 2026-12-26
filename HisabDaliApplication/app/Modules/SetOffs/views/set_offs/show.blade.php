{{-- M57.06 One setting off: before, how much, after. Prints on one page. Needs $voucher, $party, $lines, $before, $goodsCode, $mayUndo, $back. Added by hand (batch 35). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Display;
    $rows = [[__('set_offs.they_owe'), (int) ($before['owed'] ?? $voucher->total_paisa), (int) $voucher->total_paisa]];
    foreach ($lines as $l) { $goods = $l->account->code === $goodsCode; $rows[] = [$goods ? __('set_offs.we_owe_goods') : __('set_offs.fields.loan').': '.$l->description, (int) ($goods ? ($before['goods'] ?? $l->amount_paisa) : data_get($before, 'loans.'.$l->operation_id, $l->amount_paisa)), (int) $l->amount_paisa]; }
@endphp
<x-layouts.panel :title="__('set_offs.title').' '.$voucher->number">
    <a href="{{ $back[0] }}" class="btn-link !px-0 print:hidden">← {{ $back[1] }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('set_offs.title') }}: {{ $party->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($voucher->voucher_date), $voucher->number, $voucher->creator?->name])) }}</p>
    @if ($voucher->isReversed())<p class="card mb-4 max-w-2xl text-sm text-red-700" role="status">{{ __('set_offs.undone', ['day' => Display::date($voucher->reversed_at->setTimezone('Asia/Dhaka')), 'reason' => $voucher->reversal_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl overflow-x-auto text-sm">
        <table class="table w-full"><thead><tr><th class="text-left">{{ __('set_offs.what') }}</th><th class="text-right">{{ __('set_offs.before') }}</th><th class="text-right">{{ __('set_offs.cut') }}</th><th class="text-right">{{ __('set_offs.after') }}</th></tr></thead>
            <tbody>@foreach ($rows as [$name, $was, $cut])<tr><td>{{ $name }}</td><td class="text-right">{{ Money::show($was) }}</td><td class="text-right font-medium">{{ Money::show($cut) }}</td><td class="text-right">{{ Money::show($was - $cut) }}</td></tr>@endforeach</tbody></table>
        <p class="mt-2 text-gray-600">{{ __('set_offs.help.no_money') }}</p>
        @if ($voucher->notes)<p class="mt-2">{{ $voucher->notes }}</p>@endif
        <p class="mt-10 hidden justify-between print:flex"><span>{{ __('set_offs.sign_us') }}</span><span>{{ __('set_offs.sign_them') }}</span></p>
    </section>
    <p class="mb-4 flex flex-wrap gap-2 print:hidden"><button type="button" onclick="window.print()" class="btn-secondary">{{ __('set_offs.print') }}</button><a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link">{{ __('set_offs.voucher', ['number' => $voucher->number]) }}</a></p>
    @if ($mayUndo)
        <details class="card max-w-2xl print:hidden" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('set_offs.undo') }}</summary>
            <form method="POST" action="{{ route('panel.set_offs.undo', $voucher) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('set_offs.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="__('set_offs.help.undo')" />
                <button type="submit" class="btn-danger">{{ __('set_offs.undo') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
