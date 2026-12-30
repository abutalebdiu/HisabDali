{{-- M16.02 (batch 50) The buyer picked a union, but who does a service works in whole upazilas: said in one line, so nobody thinks the union was forgotten. Needs $where: page (one service) or list (the services of the search). Added by hand. --}}
@php use App\Modules\Storefront\Support\BuyerArea; use App\Support\Site\Unions; use App\Support\Site\Upazilas; @endphp
@if (($pickedUnion = BuyerArea::union()) !== null)
    <p class="mt-3 rounded-xl bg-teal-50 px-4 py-2 text-sm text-teal-900">{{ __('services_public.union.'.$where, ['union' => Unions::label(BuyerArea::district(), BuyerArea::upazila(), $pickedUnion), 'upazila' => Upazilas::label(BuyerArea::district(), BuyerArea::upazila())]) }}</p>
@endif
