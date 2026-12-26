{{-- M63.01, M63.02 On the page of a sale: numbers still to be written, which piece came back, and the cards of its warranties. Needs $sale. Empty for every other sale. Written by hand (batch 38). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M63') && $sale->status === \App\Models\Voucher::POSTED)
    @php
        $serialOpen = array_sum(array_column(\App\Modules\Serials\Support\Missing::ofSale($sale), 'missing'));
        $serialBack = array_sum(array_column(\App\Modules\Serials\Support\SerialBook::backOpen($sale), 'count'));
        $serialCards = \App\Support\Access\Access::allows('commerce.phone_shop.warranty.view') && \App\Modules\Warranties\Models\Warranty::query()->where('voucher_id', $sale->getKey())->where('state', 'active')->exists();
    @endphp
    @if ($serialOpen > 0 || $serialBack > 0 || $serialCards)
        <section @class(['card mb-4 flex flex-wrap items-center gap-3 text-sm print:hidden', 'border-amber-300 bg-amber-50' => $serialOpen + $serialBack > 0])>
            @if ($serialOpen > 0)<p>{{ __('serials.sale_open', ['n' => \App\Support\Display::number($serialOpen)]) }}</p>@endif
            @if ($serialBack > 0)<p>{{ __('serials.back_open', ['n' => \App\Support\Display::number($serialBack)]) }}</p>@endif
            @if ($serialOpen + $serialBack > 0)@allowed('commerce.phone_shop.serial.manage')<a href="{{ route('panel.serials.sale', $sale) }}" class="btn-primary">{{ __('serials.write') }}</a>@endallowed @endif
            @if ($serialCards)<a href="{{ route('panel.warranties.cards', $sale) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('serials.cards') }}</a>@endif
        </section>
    @endif
@endif
