{{-- M45.05 On the page of a voucher: the bill, the entry of money or the security it belongs to. Needs $voucher. Added by hand (batch 28). --}}
@php
    use App\Modules\ConBills\Support\BillKeeper; use App\Modules\ConBills\Support\ClientMoney;
    $bill = BillKeeper::billOf($voucher); $security = BillKeeper::securityOf($voucher); $entry = ClientMoney::entryOf($voucher);
    [$to, $say] = match (true) {
        $bill !== null => [route('panel.con_bills.show', $bill), $bill->project->name.': '.$bill->label()],
        $security !== null => [route('panel.con_bills.securities.show', $security), $security->project->name.': '.$security->kindLabel()],
        $entry !== null => [route('panel.con_bills.money.show', $entry), implode(': ', array_filter([$entry->project?->name, $entry->kindLabel()]))],
        default => [null, null],
    };
@endphp
@if ($to)@allowed('service.contractor.bill.view')<p class="mb-4 mt-2 text-sm"><a href="{{ $to }}" class="underline">{{ $say }}</a></p>@endallowed @endif
