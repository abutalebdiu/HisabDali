{{-- M35.03 On the product page of the shop: where this crop comes from. Needs $listing. Shows nothing without a lot that has a QR code. Added by hand (batch 18). --}}
@php $qrLinks = App\Modules\QrCodes\Support\ShopLots::links($listing); @endphp
@foreach ($qrLinks as $qrTitle => $qrUrl)
    <p class="mt-3 text-sm"><a href="{{ $qrUrl }}" rel="nofollow" class="inline-flex items-center gap-1 font-medium text-emerald-700 hover:underline">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4']) {{ __('qr_codes.public.product_link') }}@if (count($qrLinks) > 1) ({{ $qrTitle }})@endif</a></p>
@endforeach
