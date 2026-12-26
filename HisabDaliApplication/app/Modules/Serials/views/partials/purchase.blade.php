{{-- M63.01 On the page of a purchase: how many numbers are still to be written, and the way there. Needs $purchase. Empty for goods without numbers. Written by hand (batch 38). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M63') && ($serialRows = \App\Modules\Serials\Support\Missing::ofPurchase($purchase)) !== [])
    @php $serialOpen = array_sum(array_column($serialRows, 'missing')); @endphp
    <section @class(['card mb-4 flex flex-wrap items-center justify-between gap-2 text-sm print:hidden', 'border-amber-300 bg-amber-50' => $serialOpen > 0])>
        <p>{{ $serialOpen > 0 ? __('serials.purchase_open', ['n' => \App\Support\Display::number($serialOpen)]) : __('serials.purchase_all') }}</p>
        @allowed('commerce.phone_shop.serial.manage')<a href="{{ route('panel.serials.purchase', $purchase) }}" class="{{ $serialOpen > 0 ? 'btn-primary' : 'btn-secondary' }}">{{ __($serialOpen > 0 ? 'serials.write' : 'serials.see') }}</a>@endallowed
    </section>
@endif
