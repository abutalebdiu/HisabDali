{{-- M72.03 On the page of a voucher that took money given ahead off wages: whose it is, for who may see that. Needs $voucher. Added by hand (batch 42). --}}
@allowed('commerce.brick.dadon.view')@if ($voucher->party_id)<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.brick_dadons.person', $voucher->party_id) }}" class="underline">{{ __('brick_dadons.mark') }}</a></p>@endif @endallowed
