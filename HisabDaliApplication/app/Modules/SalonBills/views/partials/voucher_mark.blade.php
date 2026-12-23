{{-- M42.03 On the page of a voucher or a sale: the salon bill, package or card it belongs to. Needs $voucher. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $bill = in_array($voucher->voucher_type, ['sale', 'salon_package_use'], true) ? \App\Modules\SalonBills\Models\SalonBill::query()->where($voucher->voucher_type === 'sale' ? 'voucher_id' : 'package_voucher_id', $voucher->id)->first() : null;
    $event = in_array($voucher->voucher_type, ['salon_package_back', 'salon_package_end', 'salon_card_back'], true) ? \App\Modules\SalonPackages\Models\SalonPlanEvent::query()->where('voucher_id', $voucher->id)->first() : null;
    $package = $voucher->voucher_type === 'salon_package' ? \App\Modules\SalonPackages\Models\SalonPackage::query()->where('voucher_id', $voucher->id)->value('id') : $event?->package_id;
    $card = $voucher->voucher_type === 'salon_card' ? \App\Modules\SalonPackages\Models\SalonCardTerm::query()->where('voucher_id', $voucher->id)->value('card_id') : $event?->card_id;
@endphp
@if ($bill)@allowed('service.salon.bill.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.salon_bills.show', $bill) }}" class="underline">{{ __('salon_bills.mark.bill') }}</a>@if ($bill->package_paisa > 0 && $voucher->voucher_type === 'sale') · {{ __('salon_bills.mark.package', ['sum' => Money::show($bill->package_paisa)]) }}@endif</p>@endallowed
@elseif ($package || $card)@allowed('service.salon.package.view')<p class="mb-4 mt-2 text-sm"><a href="{{ $package ? route('panel.salon_packages.show', $package) : route('panel.salon_packages.cards.show', $card) }}" class="underline">{{ __($package ? 'salon_bills.mark.of_package' : 'salon_bills.mark.of_card') }}</a></p>@endallowed @endif
