{{-- M42.04 On the page of a voucher: the closed month it belongs to. Needs $voucher. Added by hand (batch 26). --}}
@php $commissionMonth = (string) (((array) $voucher->meta)['month'] ?? ''); @endphp
@allowed('service.salon.commission.view')<p class="mb-4 text-sm"><a href="{{ $commissionMonth !== '' ? route('panel.salon_commission.index', ['month' => $commissionMonth]) : route('panel.salon_commission.payments') }}" class="btn-link !px-0">{{ __('salon_commission.title') }}{{ $commissionMonth !== '' ? ': '.\App\Modules\Budgets\Support\Months::label($commissionMonth) : '' }}</a></p>@endallowed
