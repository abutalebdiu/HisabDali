{{-- M48.05 On the page and the print of a voucher: the fund it stands on, or the two funds money was moved between. Needs $voucher. ['plain' => true] without a link, for paper. Added by hand (batch 30). --}}
@if ($voucher->fund_id !== null || $voucher->voucher_type === 'fund_move')
    @php
        $markNames = \App\Modules\Funds\Support\Funds::names(\App\Models\Business::query()->findOrFail($voucher->business_id));
        $markWords = $voucher->voucher_type === 'fund_move'
            ? \App\Modules\Funds\Support\Funds::say('mark.moved', ['from' => $markNames[$voucher->metaValue('from_fund') ?? ''] ?? '', 'to' => $markNames[$voucher->metaValue('to_fund') ?? ''] ?? ''])
            : \App\Modules\Funds\Support\Funds::say('mark.of', ['fund' => $markNames[$voucher->fund_id] ?? '']);
        $markLink = ! ($plain ?? false) && \App\Modules\Funds\Support\Funds::allows('fund.view') && \Illuminate\Support\Facades\Route::has('panel.funds.show');
    @endphp
    <p class="mb-4 mt-2 text-sm">@if ($markLink)<a href="{{ $voucher->fund_id !== null ? route('panel.funds.show', $voucher->fund_id) : route('panel.funds.move') }}" class="underline">{{ $markWords }}</a>@else{{ $markWords }}@endif</p>
@endif
