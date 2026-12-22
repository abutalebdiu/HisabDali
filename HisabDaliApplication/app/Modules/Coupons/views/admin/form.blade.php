{{-- M21.01 One coupon (/admin/coupons/create, …/edit). Needs what coupons::partials.form needs. Added by hand (batch 18). --}}
@php $title = __($coupon->exists ? 'coupon.edit' : 'coupon.new'); @endphp
<x-layouts.admin :title="$title">
    <a href="{{ route('admin.coupons.index') }}" class="btn-link !px-0">← {{ __('coupon.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @include('coupons::partials.form', ['area' => 'admin'])
</x-layouts.admin>
