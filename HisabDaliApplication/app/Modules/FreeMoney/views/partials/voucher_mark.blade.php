{{-- M47.03 On the page of a voucher: the withdrawal or the wallet it belongs to. Needs $voucher. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeMoney\Models\FreeWalletMove; use App\Modules\FreeMoney\Models\FreeWithdrawal;
    $withdrawal = $voucher->voucher_type === 'free_withdraw' ? FreeWithdrawal::query()->with('wallet')->where('voucher_id', $voucher->getKey())->first() : null;
    $move = $withdrawal === null ? FreeWalletMove::query()->with('wallet')->where('voucher_id', $voucher->getKey())->first() : null;
@endphp
@if ($withdrawal !== null || $move !== null)@allowed('service.freelance.wallet.view')<p class="mb-4 mt-2 text-sm"><a href="{{ $withdrawal !== null ? route('panel.free_wallets.withdrawals.show', $withdrawal) : route('panel.free_wallets.show', $move->wallet_id) }}" class="underline">{{ ($withdrawal ?? $move)->wallet->label() }}: {{ $withdrawal !== null ? __('free_money.withdraw.list') : $move->kindLabel() }}</a></p>@endallowed @endif
