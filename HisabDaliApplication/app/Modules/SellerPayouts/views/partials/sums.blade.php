{{-- M18.11 How the sum of a payout comes about. Needs $payout. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="space-y-1 text-sm">
    <div class="flex justify-between gap-4"><dt>{{ __('seller_payout.fields.left_paisa') }}</dt><dd>{{ Money::show($payout->left_paisa) }}</dd></div>
    @foreach (['withheld_paisa', 'fee_paisa', 'offset_paisa'] as $key)
        @if ($payout->{$key} > 0)<div class="flex justify-between gap-4 text-gray-600"><dt>{{ __('seller_payout.fields.'.$key) }}</dt><dd>− {{ Money::show($payout->{$key}) }}</dd></div>@endif
    @endforeach
    <div class="flex justify-between gap-4 border-t border-gray-200 pt-1 text-base font-semibold"><dt>{{ __('seller_payout.fields.net_paisa') }}</dt><dd>{{ Money::show($payout->net_paisa) }}</dd></div>
</dl>
