{{-- M52.04 On the page of a voucher (Vouchers): the loan it belongs to. Needs $voucher. Added by hand (batch 32). --}}
@php $lent = \App\Modules\Loans\Models\Loan::query()->where('operation_id', $voucher->operation_id)->first(); @endphp
@if ($lent)<p class="mb-4 text-sm">@allowed('home.personal.lending.view')<a href="{{ route('panel.home_lending.show', $lent) }}" class="btn-link !px-0">{{ __('home_lending.mark') }}</a>@endallowed</p>@endif
