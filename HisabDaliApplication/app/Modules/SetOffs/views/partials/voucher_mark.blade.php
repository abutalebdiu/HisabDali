{{-- M57.06 On the page of a voucher: the paper of the setting off. Needs $voucher. Added by hand (batch 35). --}}
@allowed('core.ledger.loan.view')<p class="mb-4 text-sm"><a href="{{ route('panel.set_offs.show', $voucher) }}" class="btn-link !px-0">{{ __('set_offs.of_voucher') }}</a></p>@endallowed
